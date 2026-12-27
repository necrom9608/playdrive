<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Zet de Loyverse-export (bonnen + bonlijnen) om naar orders met source = 'loyverse'.
 *
 *   php artisan playdrive:import-loyverse bonnen.csv lijnen.csv --dry-run
 *   php artisan playdrive:import-loyverse bonnen.csv lijnen.csv --until=JJJJ-MM-DD
 *
 * - Bedragen zijn netto (na korting); het ordertotaal is altijd de som van de orderlijnen.
 * - Een restitutie is in Loyverse een aparte, negatieve bon. Ze krijgt geen refund_amount, anders
 *   zou het verkoopscherm ze een tweede keer aftrekken.
 * - Bonnen worden herkend op bonnummer: opnieuw draaien werkt bij en verdubbelt niets.
 * - Alles of niets: bij een fout wordt de hele import teruggedraaid.
 */
class ImportLoyverseCommand extends Command
{
    private const SOURCE = 'loyverse';

    private const VAT_RATES = [0.0, 6.0, 12.0, 21.0];

    /** Periode van de overgang van Loyverse naar Playdrive, voor de vergelijking per dag. */
    private const OVERLAP = ['2026-03-15', '2026-04-15'];

    private const REQUIRED_COLUMNS = [
        'orders' => ['source', 'source_reference'],
        'order_items' => ['source', 'source_reference', 'legacy_category', 'legacy_article_number'],
    ];

    private const RECEIPT_COLUMNS = [
        'Datum', 'Bon nummer', 'Bon soort', 'Netto-omzet', 'Betaalwijzen', 'Omschrijving', 'POS', 'Winkel', 'Naam medewerker', 'Status',
    ];

    private const ITEM_COLUMNS = ['Bon nummer', 'Categorie', 'Art.nr.', 'Artikel', 'Aantal', 'Netto-omzet', 'Btw'];

    protected $signature = 'playdrive:import-loyverse
        {receipts : Pad naar receipts CSV}
        {items : Pad naar receipts-by-item CSV}
        {--until= : Laatste dag die geïmporteerd wordt (JJJJ-MM-DD), verplicht bij een echte import}
        {--tenant=1 : Tenant ID}
        {--dry-run : Alleen controleren en tellen, schrijft niets}
        {--force : Niet om bevestiging vragen}';

    protected $description = 'Importeer Loyverse receipts en receipt-items naar Playdrive';

    protected array $categoryVatMap = [
        'inkom' => 6.00,
        'drank' => 21.00,
        'snacks' => 21.00,
    ];

    protected array $legacyProductAliases = [
        // Toegang
        'student dag' => 'inkom kind / student dagticket',
        'student 2u' => 'inkom kind / student 2u',
        'student 1u' => 'inkom kind / student 1u',
        'volwassenen dag' => 'inkom volwassene dagticket',
        'volwassenen 2u' => 'inkom volwassene 2u',
        'volwassenen 1u' => 'inkom volwassene 1u',

        // Abonnementen
        'abonnement student' => 'abonnement kind / student',
        'abonnement volwassenen' => 'abonnement volwassene',
        'abonnement volwassene' => 'abonnement volwassene',
        'abonnement kind student' => 'abonnement kind / student',

        // Drank
        'coca cola' => 'coca-cola',
        'coca cola zero' => 'coca-cola zero',
        'fanta' => 'fanta',
        'sprite' => 'sprite',
        'red bull' => 'red bull',
        'lipton ice tea' => 'fusetea peach',
        'lipton ice-tea' => 'fusetea peach',
        'thee' => 'tea',
        'tea' => 'tea',
        'koffie decafe' => 'koffie décafe',

        // Alcohol
        'witte wijn flesje' => 'witte wijn',
        'rode wijn santa tierra carmenere' => 'rode wijn',
        'cava gran baron brut' => 'cava',
        'lefort trippel' => null,

        // Snacks
        'soep' => 'tomatensoep',
        'popcorn large' => 'popcorn',

        // Legacy / geen goede match
        'verjaardagdsformule' => null,
        'verjaardag' => null,
        'mario kart tornooi' => null,
        'mario kart tornooi korting' => null,
        'cadeaubon' => null,
        'opleg' => null,
        'sleutelhanger' => null,
        'fanta lemon' => 'eaumega citroen',


    ];

    public function handle(): int
    {
        try {
            return $this->import();
        } catch (RuntimeException $e) {
            // Databasefouten zijn ook RuntimeExceptions; de transactie is dan al teruggedraaid.
            $this->error($e->getMessage());
            $this->error('Er werd niets geïmporteerd.');

            return self::FAILURE;
        }
    }

    protected function import(): int
    {
        $tenantId = (int) $this->option('tenant');
        $dryRun = (bool) $this->option('dry-run');
        $until = $this->untilDate($dryRun);
        $tenant = Tenant::query()->find($tenantId) ?? throw new RuntimeException("Tenant {$tenantId} bestaat niet.");

        $this->line("Zaak: {$tenant->name} (tenant {$tenantId})");
        $this->line('Laatste importdag: ' . ($until?->format('d/m/Y') ?? 'geen (volledig bestand)'));

        $blockers = $this->databaseProblems();
        foreach ($blockers as $problem) {
            $dryRun ? $this->warn("Let op: {$problem}") : $this->error($problem);
        }
        if ($blockers && ! $dryRun) {
            throw new RuntimeException('De database is niet klaar voor de import.');
        }

        $itemsByReceipt = [];
        foreach ($this->readCsv($this->argument('items'), self::ITEM_COLUMNS) as $row) {
            $itemsByReceipt[trim((string) $row['Bon nummer'])][] = $row;
        }

        $productMaps = $this->buildProductMaps($tenantId);
        $unmatched = [];
        $all = [];
        foreach ($this->readCsv($this->argument('receipts'), self::RECEIPT_COLUMNS) as $row) {
            $number = trim((string) $row['Bon nummer']);

            if ($number === '') {
                continue;
            }
            if (isset($all[$number])) {
                throw new RuntimeException("Bon {$number} staat dubbel in het bestand.");
            }

            $all[$number] = $this->mapReceipt($tenantId, $number, $row, $itemsByReceipt[$number] ?? [], $productMaps);
        }

        if (! $all) {
            throw new RuntimeException('Het bestand met bonnen is leeg.');
        }

        $receipts = $until
            ? array_filter($all, fn (array $receipt) => $receipt['date']->lte($until->copy()->endOfDay()))
            : $all;

        $existing = Order::query()
            ->where('tenant_id', $tenantId)
            ->where('source', self::SOURCE)
            ->pluck('id', 'source_reference')
            ->all();

        $this->showYears($receipts);
        $this->showOverlap($tenantId, $all, $until);

        $updates = count(array_intersect_key($receipts, $existing));
        $this->line(sprintf('Nieuwe bonnen: %d · al aanwezig (worden bijgewerkt): %d · na de einddatum (niet mee): %d', count($receipts) - $updates, $updates, count($all) - count($receipts)));

        $leftBehind = count(array_diff_key($existing, $receipts));
        if ($leftBehind > 0) {
            $this->warn("In Playdrive staan {$leftBehind} Loyverse-bonnen die buiten deze import vallen. Die blijven staan.");
        }

        foreach ($receipts as $receipt) {
            foreach ($receipt['items'] as $item) {
                if (! $item['product_id']) {
                    $key = ($item['legacy_category'] ?? '-') . ' :: ' . $item['name'];
                    $unmatched[$key] = ($unmatched[$key] ?? 0) + 1;
                }
            }
        }
        if ($unmatched) {
            arsort($unmatched);
            $this->newLine();
            $this->line('Artikels zonder gekoppeld product (tonen hun oude categorie):');
            $this->table(['Categorie :: Artikel', 'Aantal lijnen'], array_map(null, array_keys(array_slice($unmatched, 0, 100)), array_slice($unmatched, 0, 100)));
        }

        if ($dryRun) {
            $this->info('Proefimport voltooid. Er werd niets opgeslagen.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm(count($receipts) . " bonnen t.e.m. {$until->format('d/m/Y')} importeren voor {$tenant->name}?")) {
            $this->warn('Import geannuleerd. Er werd niets opgeslagen.');

            return self::FAILURE;
        }

        DB::transaction(fn () => $this->write($tenantId, $receipts, $existing));

        $this->newLine();
        $this->info('Import voltooid: ' . count($receipts) . ' bonnen.');

        return self::SUCCESS;
    }

    protected function untilDate(bool $dryRun): ?Carbon
    {
        $value = $this->option('until');

        if (! $value) {
            return $dryRun ? null : throw new RuntimeException('Geef de laatste importdag mee, bijvoorbeeld --until=2026-03-27.');
        }

        $date = Carbon::hasFormat($value, 'Y-m-d') ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : null;

        // 31 februari zou anders stil 3 maart worden.
        if ($date?->toDateString() !== $value) {
            throw new RuntimeException("Ongeldige datum '{$value}'. Gebruik JJJJ-MM-DD.");
        }

        return $date;
    }

    /** Redenen waarom een echte import nu niet (veilig) kan. */
    protected function databaseProblems(): array
    {
        $problems = [];

        foreach (self::REQUIRED_COLUMNS as $table => $columns) {
            foreach (array_diff($columns, Schema::getColumnListing($table)) as $column) {
                $problems[] = "kolom {$table}.{$column} ontbreekt (draai eerst de migraties).";
            }
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            if (str_contains(strtolower(Schema::getColumnType('order_items', 'quantity', true)), 'unsigned')) {
                $problems[] = 'order_items.quantity kan geen negatief aantal bewaren, nodig voor restituties (draai eerst de migraties).';
            }

            $engines = DB::table('information_schema.tables')
                ->where('table_schema', DB::getDatabaseName())
                ->whereIn('table_name', ['orders', 'order_items'])
                ->selectRaw('table_name as name, engine as engine')
                ->pluck('engine', 'name');

            foreach ($engines as $table => $engine) {
                if (strtolower((string) $engine) !== 'innodb') {
                    $problems[] = "tabel {$table} gebruikt {$engine}: een mislukte import kan daar niet teruggedraaid worden.";
                }
            }
        }

        return $problems;
    }

    /** @return array{date: Carbon, order: array, items: array} */
    protected function mapReceipt(int $tenantId, string $number, array $row, array $itemRows, array $productMaps): array
    {
        $date = $this->parseDate($row['Datum']) ?? throw new RuntimeException("Bon {$number} heeft geen datum.");
        $status = $this->mapOrderStatus($row);
        $total = $this->toMoney($row['Netto-omzet']);

        $items = [];
        foreach ($itemRows as $index => $itemRow) {
            $items[] = $this->mapItem($itemRow, $index + 1, $productMaps);
        }

        $itemTotal = round(array_sum(array_column($items, 'line_total_incl_vat')), 2);
        if (abs($itemTotal - $total) > 0.004) {
            throw new RuntimeException("Bon {$number}: de lijnen ({$itemTotal}) kloppen niet met het bontotaal ({$total}).");
        }

        return [
            'date' => $date,
            'order' => [
                'tenant_id' => $tenantId,
                'registration_id' => null,
                'status' => $status,
                'source' => self::SOURCE,
                'source_reference' => $number,
                'subtotal_excl_vat' => round(array_sum(array_column($items, 'line_subtotal_excl_vat')), 2),
                'total_vat' => round(array_sum(array_column($items, 'line_vat')), 2),
                'total_incl_vat' => $total,
                'payment_method' => $this->mapPaymentMethod($row['Betaalwijzen']),
                'invoice_requested' => false,
                'paid_at' => $status === Order::STATUS_PAID ? $date : null,
                'cancelled_at' => $status === Order::STATUS_CANCELLED ? $date : null,
                'refund_amount' => null,
                'refund_method' => null,
                'refunded_at' => null,
                'refund_reason' => null,
                'notes' => $this->buildOrderNotes($row),
            ],
            'items' => $items,
        ];
    }

    protected function mapItem(array $row, int $sortOrder, array $productMaps): array
    {
        $name = trim((string) $row['Artikel']) ?: 'Onbekend artikel';
        $quantity = $this->toInt($row['Aantal'] ?? 1);
        $vatRate = $this->determineVatRate($row);
        $total = $this->toMoney($row['Netto-omzet']);
        $subtotal = $this->calculateExclVat($total, $vatRate);
        $unitPrice = abs($this->toMoney($total / max(abs($quantity), 1)));

        return [
            'product_id' => $this->findMatchingProduct($productMaps, $name, (string) $row['Categorie'])?->id,
            'name' => $name,
            'quantity' => $quantity,
            'vat_rate' => $vatRate,
            'unit_price_incl_vat' => $unitPrice,
            'unit_price_excl_vat' => $this->calculateExclVat($unitPrice, $vatRate),
            'line_total_incl_vat' => $total,
            'line_subtotal_excl_vat' => $subtotal,
            'line_vat' => $this->toMoney($total - $subtotal),
            'sort_order' => $sortOrder,
            'source' => self::SOURCE,
            'source_reference' => $this->buildItemSourceReference($row),
            'legacy_category' => $this->normalizeCategory($row['Categorie']),
            'legacy_article_number' => $this->normalizeNullableString($row['Art.nr.']),
        ];
    }

    protected function write(int $tenantId, array $receipts, array $existing): void
    {
        $bar = $this->output->createProgressBar(count($receipts));
        $bar->start();

        foreach ($receipts as $number => $receipt) {
            $order = isset($existing[$number]) ? Order::query()->findOrFail($existing[$number]) : new Order();
            $order->fill($receipt['order'])->save();

            if (isset($existing[$number])) {
                $order->items()->delete();
            }
            foreach ($receipt['items'] as $item) {
                OrderItem::query()->create(['order_id' => $order->id] + $item);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        // Nog binnen de transactie: klopt wat er staat met het bestand? Anders alles terug.
        $orders = Order::query()->where('tenant_id', $tenantId)->where('source', self::SOURCE)
            ->pluck('total_incl_vat', 'source_reference')->all();
        $stored = array_intersect_key($orders, $receipts);
        $expected = array_sum(array_map(fn (array $receipt) => $receipt['order']['total_incl_vat'], $receipts));

        if (count($stored) !== count($receipts) || abs(array_sum(array_map('floatval', $stored)) - $expected) > 0.01) {
            throw new RuntimeException('Controle na het wegschrijven klopt niet met het bestand.');
        }
    }

    protected function showYears(array $receipts): void
    {
        $years = [];
        foreach ($receipts as $receipt) {
            $year = $receipt['date']->format('Y');
            $years[$year] ??= ['paid' => 0, 'net' => 0.0, 'cancelled' => 0];

            if ($receipt['order']['status'] === Order::STATUS_CANCELLED) {
                $years[$year]['cancelled']++;
                continue;
            }

            $years[$year]['paid']++;
            $years[$year]['net'] += $receipt['order']['total_incl_vat'];
        }
        ksort($years);

        $rows = [];
        foreach ($years as $year => $data) {
            $rows[] = [$year, $data['paid'], $this->euro($data['net']), $data['cancelled']];
        }
        $rows[] = ['Totaal', array_sum(array_column($years, 'paid')), $this->euro(array_sum(array_column($years, 'net'))), array_sum(array_column($years, 'cancelled'))];

        $this->newLine();
        $this->table(['Jaar', 'Bonnen', 'Netto-omzet', 'Geannuleerd (telt niet mee)'], $rows);
    }

    /** Loyverse naast Playdrive, dag per dag, om de overgangsdag te kiezen. */
    protected function showOverlap(int $tenantId, array $all, ?Carbon $until): void
    {
        [$from, $to] = self::OVERLAP;
        $days = [];

        foreach ($all as $receipt) {
            $day = $receipt['date']->toDateString();
            if ($day >= $from && $day <= $to && $receipt['order']['status'] === Order::STATUS_PAID) {
                $days[$day]['loyverse'][] = $receipt['order']['total_incl_vat'];
            }
        }

        Order::query()
            ->where('tenant_id', $tenantId)
            ->where('status', Order::STATUS_PAID)
            ->whereNull('cancelled_at')
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', self::SOURCE))
            ->whereBetween('paid_at', ["{$from} 00:00:00", "{$to} 23:59:59"])
            ->get(['paid_at', 'total_incl_vat', 'refund_amount'])
            ->each(function (Order $order) use (&$days) {
                $days[$order->paid_at->toDateString()]['playdrive'][] = (float) $order->total_incl_vat - (float) $order->refund_amount;
            });

        $rows = [];
        for ($day = Carbon::parse($from); $day->toDateString() <= $to; $day->addDay()) {
            $loyverse = $days[$day->toDateString()]['loyverse'] ?? [];
            $playdrive = $days[$day->toDateString()]['playdrive'] ?? [];
            $rows[] = [
                $day->locale('nl')->isoFormat('dd DD/MM/YYYY'),
                count($loyverse) ?: '-', $loyverse ? $this->euro(array_sum($loyverse)) : '-',
                count($playdrive) ?: '-', $playdrive ? $this->euro(array_sum($playdrive)) : '-',
                match (true) {
                    ! $loyverse => '',
                    $until && $day->gt($until) => 'niet geïmporteerd',
                    (bool) $playdrive => 'BEIDE',
                    default => '',
                },
            ];
        }

        $this->line('Overgang van Loyverse naar Playdrive, per dag:');
        $this->table(['Dag', 'Loyverse bonnen', 'Loyverse netto', 'Playdrive bonnen', 'Playdrive netto', ''], $rows);
    }

    protected function euro(float $amount): string
    {
        return '€ ' . number_format($amount, 2, ',', '.');
    }

    protected function buildOrderNotes(array $row): string
    {
        $parts = [
            'Loyverse import',
            'Bon: ' . trim((string) ($row['Bon nummer'] ?? '')),
            'Type: ' . trim((string) ($row['Bon soort'] ?? '')),
            'POS: ' . trim((string) ($row['POS'] ?? '')),
            'Winkel: ' . trim((string) ($row['Winkel'] ?? '')),
            'Medewerker: ' . trim((string) ($row['Naam medewerker'] ?? '')),
        ];

        if (! empty($row['Omschrijving'])) {
            $parts[] = 'Omschrijving: ' . trim((string) $row['Omschrijving']);
        }

        return implode(' | ', array_filter($parts));
    }

    protected function buildItemSourceReference(array $row): string
    {
        return implode('|', [
            trim((string) ($row['Bon nummer'] ?? '')),
            trim((string) ($row['Art.nr.'] ?? '')),
            trim((string) ($row['Artikel'] ?? '')),
        ]);
    }

    protected function buildProductMaps(int $tenantId): array
    {
        $products = Product::query()
            ->with('category')
            ->where('tenant_id', $tenantId)
            ->get();

        $byName = [];
        $byCategoryAndName = [];

        foreach ($products as $product) {
            $nameKey = $this->normalizeKey($product->name);
            $byName[$nameKey] ??= $product;

            $categoryName = $product->category?->name ?? '';
            $catKey = $this->normalizeKey($categoryName) . '|' . $nameKey;
            $byCategoryAndName[$catKey] ??= $product;
        }

        return [
            'by_name' => $byName,
            'by_category_and_name' => $byCategoryAndName,
        ];
    }

    protected function findMatchingProduct(array $maps, string $name, string $category): ?Product
    {
        $nameKey = $this->normalizeKey($name);
        $categoryKey = $this->normalizeKey($category);

        if (array_key_exists($nameKey, $this->legacyProductAliases)) {
            $alias = $this->legacyProductAliases[$nameKey];

            if ($alias === null) {
                return null;
            }

            $aliasedNameKey = $this->normalizeKey($alias);
            $aliasedCategoryAndName = $categoryKey . '|' . $aliasedNameKey;

            if (isset($maps['by_category_and_name'][$aliasedCategoryAndName])) {
                return $maps['by_category_and_name'][$aliasedCategoryAndName];
            }

            if (isset($maps['by_name'][$aliasedNameKey])) {
                return $maps['by_name'][$aliasedNameKey];
            }
        }

        $categoryAndName = $categoryKey . '|' . $nameKey;

        if (isset($maps['by_category_and_name'][$categoryAndName])) {
            return $maps['by_category_and_name'][$categoryAndName];
        }

        if (isset($maps['by_name'][$nameKey])) {
            return $maps['by_name'][$nameKey];
        }

        return null;
    }

    protected function mapOrderStatus(array $row): string
    {
        $status = Str::lower(trim((string) ($row['Status'] ?? '')));
        $type = Str::lower(trim((string) ($row['Bon soort'] ?? '')));

        if ($status === 'geannuleerd') {
            return Order::STATUS_CANCELLED;
        }

        if ($type === 'restitutie') {
            return Order::STATUS_PAID;
        }

        return Order::STATUS_PAID;
    }

    /** "Sumup" is de betaalterminal van toen. Bij gemengde bonnen geeft Loyverse geen verdeling mee. */
    protected function mapPaymentMethod(?string $value): ?string
    {
        $methods = collect(explode(',', Str::lower((string) $value)))
            ->map(fn (string $part) => trim($part))
            ->filter()
            ->map(fn (string $part) => match ($part) {
                'cash', 'contant' => 'cash',
                'card', 'kaart', 'bancontact', 'sumup' => 'card',
                default => Str::slug($part, '_'),
            })
            ->unique();

        return $methods->count() > 1 ? 'gemengd' : $methods->first();
    }

    protected function determineVatRate(array $row): float
    {
        $categoryKey = $this->normalizeKey((string) $row['Categorie']);

        if (isset($this->categoryVatMap[$categoryKey])) {
            return $this->categoryVatMap[$categoryKey];
        }

        // Zonder categorie: het wettelijke tarief dat het dichtst bij de btw in de export ligt.
        $net = abs($this->toMoney($row['Netto-omzet']));
        $vat = abs($this->toMoney($row['Btw']));
        $rate = $vat / max($net - $vat, 0.01) * 100;

        return collect(self::VAT_RATES)->sortBy(fn (float $legal) => abs($legal - $rate))->first();
    }

    protected function calculateExclVat(float $incl, float $vatRate): float
    {
        if ($vatRate <= 0) {
            return $this->toMoney($incl);
        }

        return $this->toMoney($incl / (1 + ($vatRate / 100)));
    }

    protected function parseDate($value): ?Carbon
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return Carbon::createFromFormat('d-m-Y H:i', $value, config('app.timezone'));
    }

    protected function toMoney($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        $value = trim((string) $value);
        $value = str_replace(['€', ' '], '', $value);

        if (str_contains($value, ',')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        }

        return round((float) $value, 2);
    }

    protected function toInt($value): int
    {
        return (int) round((float) str_replace(',', '.', (string) $value));
    }

    protected function normalizeKey(?string $value): string
    {
        return Str::of((string) $value)
            ->lower()
            ->ascii()
            ->replace('&', 'en')
            ->replaceMatches('/[^a-z0-9]+/u', ' ')
            ->trim()
            ->value();
    }

    protected function normalizeNullableString($value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }

    /** Zelfde schrijfwijze als de productcategorieën (Inkom, Drank, Snacks), zodat ze samen tellen. */
    protected function normalizeCategory(?string $value): ?string
    {
        $value = $this->normalizeNullableString($value);

        return $value === null ? null : Str::ucfirst(Str::lower($value));
    }

    /** Leest enkel de gevraagde kolommen; klantnamen en contactgegevens worden dus niet ingelezen. */
    protected function readCsv(string $path, array $columns): \Generator
    {
        $handle = is_file($path) ? fopen($path, 'r') : false;

        if (! $handle) {
            throw new RuntimeException("Bestand niet gevonden: {$path}");
        }

        try {
            $headers = array_map(
                fn ($header) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $header)),
                fgetcsv($handle, 0, ',', '"', '\\') ?: []
            );
            $positions = array_flip($headers);

            if ($missing = array_diff($columns, $headers)) {
                throw new RuntimeException("In {$path} ontbreken kolommen: " . implode(', ', $missing));
            }

            while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                if (trim(implode('', $data)) === '') {
                    continue;
                }

                $row = [];
                foreach ($columns as $column) {
                    $row[$column] = $data[$positions[$column]] ?? null;
                }

                yield $row;
            }
        } finally {
            fclose($handle);
        }
    }
}
