<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Support\CreatesOrderTables;
use Tests\TestCase;

/**
 * Historische verkopen uit Loyverse.
 *   php artisan test --filter=ImportLoyverseTest
 */
class ImportLoyverseTest extends TestCase
{
    use CreatesOrderTables;

    private const RECEIPT_HEADER = 'Datum,Bon nummer,Bon soort,Bruto-omzet,Kortingen,Netto-omzet,Btw,Betaalwijzen,Omschrijving,POS,Winkel,Naam medewerker,Naam klant,Status';
    private const ITEM_HEADER = 'Datum,Bon nummer,Bon soort,Categorie,Art.nr.,Artikel,Aantal,Bruto-omzet,Kortingen,Netto-omzet,Btw,Status';

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOrderTables();
        $this->addLoyverseColumns();

        DB::table('product_categories')->insert(['id' => 1, 'tenant_id' => 1, 'name' => 'Drank']);
        DB::table('products')->insert(['id' => 1, 'tenant_id' => 1, 'product_category_id' => 1, 'name' => 'Coca-Cola']);

        $this->files = [
            $this->csv(self::RECEIPT_HEADER, [
                '10-05-2025 14:00,1-1,Verkoop,12.00,2.00,10.00,0.57,Sumup,,POS 1,Zaak,,Geheime Klant,Gesloten',
                '11-05-2025 14:00,1-2,Verkoop,2.50,0.00,2.50,0.43,Cash,,POS 1,Zaak,,,Gesloten',
                '12-05-2025 14:00,1-3,Verkoop,9.00,0.00,9.00,0.51,Cash,,POS 1,Zaak,,,Geannuleerd',
                '20-03-2026 14:00,1-4,Restitutie,-2.50,0.00,-2.50,-0.43,"Cash, Sumup",,POS 1,Zaak,,,Gesloten',
                '28-03-2026 23:59,1-5,Verkoop,6.00,0.00,6.00,0.34,Card,,POS 1,Zaak,,,Gesloten',
                '29-03-2026 00:00,1-6,Verkoop,7.00,0.00,7.00,0.40,Card,,POS 1,Zaak,,,Gesloten',
            ]),
            $this->csv(self::ITEM_HEADER, [
                '10-05-2025 14:00,1-1,Verkoop,INKOM,10001,Oud ticket,2,12.00,2.00,10.00,0.57,Gesloten',
                '11-05-2025 14:00,1-2,Verkoop,DRANK,10002,Coca Cola,1,2.50,0.00,2.50,0.53,Gesloten',
                '12-05-2025 14:00,1-3,Verkoop,INKOM,10001,Oud ticket,1,9.00,0.00,9.00,0.51,Geannuleerd',
                '20-03-2026 14:00,1-4,Restitutie,DRANK,10002,Coca Cola,-1,-2.50,0.00,-2.50,-0.43,Gesloten',
                '28-03-2026 23:59,1-5,Verkoop,INKOM,10001,Oud ticket,1,6.00,0.00,6.00,0.34,Gesloten',
                '29-03-2026 00:00,1-6,Verkoop,,10003,Los artikel,1,7.00,0.00,7.00,1.49,Gesloten',
            ]),
        ];
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    private function csv(string $header, array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'loyverse_test_');
        file_put_contents($path, "\xEF\xBB\xBF" . implode("\n", [$header, ...$rows]) . "\n");

        return $path;
    }

    private function import(array $options = []): array
    {
        $code = Artisan::call('playdrive:import-loyverse', ['receipts' => $this->files[0], 'items' => $this->files[1]] + $options);

        return [$code, Artisan::output()];
    }

    private function counts(): array
    {
        return [DB::table('orders')->count(), DB::table('order_items')->count()];
    }

    public function test_dry_run_writes_nothing_and_shows_both_systems_per_day(): void
    {
        $this->order('2026-03-28 15:00:00', 33);
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (! preg_match('/^\s*(select|pragma)/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        [$code, $output] = $this->import(['--dry-run' => true]);

        $this->assertSame(0, $code, $output);
        $this->assertSame([], $writes);
        $this->assertSame([1, 1], $this->counts());
        $this->assertMatchesRegularExpression('/2025\s*\|\s*2\s*\|\s*€ 12,50\s*\|\s*1\s/u', $output);
        $this->assertMatchesRegularExpression('/2026\s*\|\s*3\s*\|\s*€ 10,50\s*\|\s*0\s/u', $output);
        $this->assertMatchesRegularExpression('#28/03/2026\s*\|\s*1\s*\|\s*€ 6,00\s*\|\s*1\s*\|\s*€ 33,00\s*\|\s*BEIDE#u', $output);
        $this->assertStringNotContainsString('Geheime Klant', $output);
    }

    public function test_real_import_needs_a_valid_end_date(): void
    {
        $this->assertSame(1, $this->import(['--force' => true])[0]);
        $this->assertSame(1, $this->import(['--force' => true, '--until' => '28-03-2026'])[0]);
        $this->assertSame(1, $this->import(['--force' => true, '--until' => '2026-02-31'])[0]);
        $this->assertSame([0, 0], $this->counts());
    }

    public function test_import_until_and_including_the_last_day(): void
    {
        Mail::fake();
        [$code, $output] = $this->import(['--force' => true, '--until' => '2026-03-28']);

        $this->assertSame(0, $code, $output);
        $this->assertSame(['1-1', '1-2', '1-3', '1-4', '1-5'], DB::table('orders')->orderBy('id')->pluck('source_reference')->all());

        $order = DB::table('orders')->where('source_reference', '1-1')->first();
        $this->assertEquals([10.0, 'card', 'paid', '2025-05-10 14:00:00'], [$order->total_incl_vat, $order->payment_method, $order->status, $order->paid_at]);
        $this->assertStringNotContainsString('Geheime Klant', $order->notes);

        $cancelled = DB::table('orders')->where('source_reference', '1-3')->first();
        $this->assertSame(['cancelled', null], [$cancelled->status, $cancelled->paid_at]);

        // Restitutie: negatieve bon zonder refund_amount, anders telt ze op sommige schermen dubbel.
        $refund = DB::table('orders')->where('source_reference', '1-4')->first();
        $this->assertEquals([-2.5, null, 'gemengd'], [$refund->total_incl_vat, $refund->refund_amount, $refund->payment_method]);

        // Orders en orderlijnen sluiten op elkaar aan, ook de btw.
        foreach (DB::table('orders')->get() as $row) {
            $lines = DB::table('order_items')->where('order_id', $row->id);
            $this->assertEqualsWithDelta($row->total_incl_vat, $lines->sum('line_total_incl_vat'), 0.001);
            $this->assertEqualsWithDelta($row->total_vat, $lines->sum('line_vat'), 0.001);
            $this->assertEqualsWithDelta($row->total_incl_vat, $row->subtotal_excl_vat + $row->total_vat, 0.001);
        }

        $items = DB::table('order_items')->orderBy('id')->get();
        $this->assertEquals([null, 'Inkom', 6, 5.0], [$items[0]->product_id, $items[0]->legacy_category, $items[0]->vat_rate, $items[0]->unit_price_incl_vat]);
        $this->assertEquals([1, 'Drank', 21], [$items[1]->product_id, $items[1]->legacy_category, $items[1]->vat_rate]);
        Mail::assertNothingOutgoing();
    }

    public function test_item_without_category_gets_the_nearest_legal_vat_rate(): void
    {
        $this->import(['--force' => true, '--until' => '2026-04-30']);

        $this->assertEquals(21, DB::table('order_items')->where('name', 'Los artikel')->value('vat_rate'));
    }

    public function test_running_twice_does_not_duplicate_or_touch_other_orders(): void
    {
        $this->order('2026-03-28 15:00:00', 33, ['source_reference' => '1-1']);
        $this->order('2026-03-28 15:00:00', 44, ['source' => 'loyverse', 'source_reference' => '1-1', 'tenant_id' => 2]);

        $this->import(['--force' => true, '--until' => '2026-03-28']);
        $first = [$this->counts(), DB::table('orders')->pluck('id')->all()];
        [$code, $output] = $this->import(['--force' => true, '--until' => '2026-03-28']);

        $this->assertSame(0, $code, $output);
        $this->assertSame([7, 7], $first[0]);
        $this->assertSame($first, [$this->counts(), DB::table('orders')->pluck('id')->all()]);
        $this->assertEquals([33, 44], DB::table('orders')->whereIn('id', [1, 2])->orderBy('id')->pluck('total_incl_vat')->all());
    }

    public function test_failure_halfway_leaves_nothing_behind(): void
    {
        $created = 0;
        Event::listen('eloquent.creating: ' . OrderItem::class, function () use (&$created) {
            if (++$created === 4) {
                throw new RuntimeException('Fout halverwege');
            }
        });

        [$code, $output] = $this->import(['--force' => true, '--until' => '2026-04-30']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Fout halverwege', $output);
        $this->assertSame(4, $created);
        $this->assertSame([0, 0], $this->counts());
    }

    public function test_lines_that_do_not_match_the_receipt_stop_the_import(): void
    {
        file_put_contents($this->files[1], str_replace('1,6.00,0.00,6.00', '1,6.00,0.00,5.00', file_get_contents($this->files[1])));

        [$code, $output] = $this->import(['--force' => true, '--until' => '2026-04-30']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Bon 1-5', $output);
        $this->assertSame([0, 0], $this->counts());
    }

    public function test_missing_columns_are_reported_before_anything_is_written(): void
    {
        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_12_27_100000_add_loyverse_columns_to_orders_tables.php', '--force' => true]);

        [$code, $output] = $this->import(['--force' => true, '--until' => '2026-04-30']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('order_items.legacy_category ontbreekt', $output);
        $this->assertSame([0, 0], $this->counts());
    }
}
