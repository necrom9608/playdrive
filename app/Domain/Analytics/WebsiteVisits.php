<?php

namespace App\Domain\Analytics;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bezoekcijfers van de eigen website van de zaak (game-inn.be) voor Rapportering.
 *
 * De website telt zelf en geeft enkel dagtotalen terug, nooit gegevens over één bezoeker.
 * De koppeling gebruikt hetzelfde adres en token als de nieuwsbrief (Tenantinstellingen).
 */
class WebsiteVisits
{
    private const PATH = '/api/statistieken/playdrive';

    private const CACHE_SECONDS = 600;

    /** Herkomst zoals de website ze indeelt => label. */
    private const SOURCES = [
        'google' => 'Google',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'zoek' => 'Andere zoekmachines',
        'ai' => 'AI-assistenten',
        'andere' => 'Andere websites',
        'rechtstreeks' => 'Rechtstreeks of onbekend',
    ];

    /** Stappen van het reservatieformulier, in volgorde. */
    private const STEPS = [
        'soort' => 'Koos wat ze plannen',
        'datum' => 'Koos een datum',
        'groep' => 'Vulde duur, uur en groep in',
        'contact' => 'Vulde contactgegevens in',
    ];

    private const TOTALS = ['visitors' => 'bezoekers', 'pageviews' => 'paginas', 'form_visitors' => 'formulier', 'reservations' => 'reservaties', 'participants' => 'personen'];

    /**
     * @return array{status: string, ...} status: ok, not_configured, refused (verkeerd token),
     *                                    outdated (website kent dit adres nog niet) of unreachable
     */
    public static function report(Tenant $tenant, CarbonImmutable $start, CarbonImmutable $end, ?CarbonImmutable $compareStart, ?CarbonImmutable $compareEnd): array
    {
        $primary = self::fetch($tenant, $start, $end);
        if ($primary['status'] !== 'ok') {
            return $primary;
        }

        // Een periode waarvan de website maar een deel telde, is geen eerlijke vergelijking.
        $since = $primary['sinds'];
        $comparison = null;
        if ($compareStart && $compareEnd && $since && $compareStart->toDateString() >= $since) {
            $comparison = self::fetch($tenant, $compareStart, $compareEnd);
            $comparison = $comparison['status'] === 'ok' ? self::totals($comparison['dagen']) : null;
        }

        $totals = self::totals($primary['dagen']);

        return [
            'status' => 'ok',
            'since' => $since,
            'primary' => $totals,
            'comparison' => $comparison,
            'sources' => collect(self::SOURCES)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])
                ->filter(fn ($row) => ($totals['sources'][$row['key']] ?? 0) + ($comparison['sources'][$row['key']] ?? 0) > 0)
                ->sortByDesc(fn ($row) => $totals['sources'][$row['key']] ?? 0)
                ->values()->all(),
            'months' => collect($primary['dagen'])
                ->groupBy(fn ($day, $date) => substr($date, 0, 7), true)
                ->map(fn ($days, $month) => ['month' => $month] + self::totals($days->all()))
                ->values()->all(),
            'funnel' => self::funnel($primary['dagen'], $primary['stappen_sinds']),
        ];
    }

    /** @param array<string, array<string, mixed>> $days */
    private static function totals(array $days): array
    {
        $totals = array_fill_keys(array_keys(self::TOTALS), 0) + ['sources' => [], 'sites' => []];

        foreach ($days as $day) {
            foreach (self::TOTALS as $key => $field) {
                $totals[$key] += (int) ($day[$field] ?? 0);
            }
            foreach (['sources' => 'bronnen', 'sites' => 'sites'] as $key => $field) {
                foreach ($day[$field] ?? [] as $name => $count) {
                    $totals[$key][$name] = ($totals[$key][$name] ?? 0) + (int) $count;
                }
            }
        }

        arsort($totals['sites']);
        $totals['sites'] = collect($totals['sites'])->take(5)->map(fn ($count, $site) => ['site' => $site, 'count' => $count])->values()->all();

        return $totals;
    }

    /** Hoe ver raken bezoekers in het reservatieformulier? Enkel over dagen waarop alle stappen geteld zijn. */
    private static function funnel(array $days, ?string $since): ?array
    {
        $days = array_filter($days, fn ($date) => $since !== null && $date >= $since, ARRAY_FILTER_USE_KEY);
        if ($days === []) {
            return null;
        }

        $steps = [['key' => 'geopend', 'label' => 'Opende het formulier', 'count' => array_sum(array_column($days, 'formulier'))]];
        foreach (self::STEPS as $key => $label) {
            $steps[] = ['key' => $key, 'label' => $label, 'count' => array_sum(array_map(fn ($day) => (int) ($day['stappen'][$key] ?? 0), $days))];
        }
        $steps[] = ['key' => 'verstuurd', 'label' => 'Verstuurde de reservatie', 'count' => array_sum(array_column($days, 'reservaties'))];

        return ['start' => array_key_first($days), 'end' => array_key_last($days), 'steps' => $steps];
    }

    private static function fetch(Tenant $tenant, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $url = self::url($tenant);
        if ($url === null) {
            return ['status' => 'not_configured'];
        }

        $query = ['van' => $start->toDateString(), 'tot' => $end->toDateString()];
        $cacheKey = 'website-visits:'.$tenant->id.':'.md5($url.implode('|', $query));
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        try {
            $response = Http::timeout(10)->connectTimeout(4)->acceptJson()
                ->withToken((string) $tenant->newsletter_token)
                ->get($url, $query);
        } catch (Throwable $e) {
            Log::warning('Websitestatistieken ophalen mislukt', ['tenant_id' => $tenant->id, 'error' => $e->getMessage()]);

            return ['status' => 'unreachable'];
        }

        if ($response->status() === 401) {
            return ['status' => 'refused'];
        }

        // Zonder het nieuwe adres antwoordt de website met een gewone pagina of een 404.
        $days = $response->json('dagen');
        if ($response->status() === 404 || ($response->successful() && ! is_array($days))) {
            return ['status' => 'outdated'];
        }
        if (! $response->successful()) {
            Log::warning('Websitestatistieken ophalen mislukt', ['tenant_id' => $tenant->id, 'status' => $response->status()]);

            return ['status' => 'unreachable'];
        }

        $data = ['status' => 'ok', 'sinds' => $response->json('sinds'), 'stappen_sinds' => $response->json('stappen_sinds'), 'dagen' => $days];
        Cache::put($cacheKey, $data, self::CACHE_SECONDS);

        return $data;
    }

    /** Zelfde website als de nieuwsbrief, ander pad. */
    private static function url(Tenant $tenant): ?string
    {
        $parts = parse_url((string) $tenant->newsletter_url);
        if (blank($tenant->newsletter_token) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').self::PATH;
    }
}
