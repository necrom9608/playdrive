<?php

namespace App\Domain\Analytics;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Hoe klanten ons vonden, geteld uit registrations.stats.
 *
 * Nieuwe reservaties bewaren een vinkje per antwoord (meerdere mogelijk). Reservaties uit het
 * vorige systeem bewaren `legacy_source`, bv. "facebook,friends" (zie ImportLegacyReservations).
 *
 * "Al eens geweest" is geen kanaal en bestond niet in het vorige systeem. Het telt daarom apart
 * (`returning`) en niet mee in `answered`, anders zijn percentages van voor en na de overstap niet
 * te vergelijken.
 */
final class CustomerSources
{
    /** Antwoorden in de volgorde waarin gelijke standen getoond worden. */
    public const LABELS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'social_media' => 'Sociale media (andere of niet opgesplitst)',
        'recommended_by_friend' => 'Aanbevolen door iemand',
        'internet' => 'Internet',
        'ai' => 'AI-assistent',
        'facade' => 'Gevel of bord',
        'newspaper' => 'Krant',
        'something_else' => 'Iets anders',
    ];

    /**
     * Tot eind 2026 vroeg Playdrive enkel "sociale media", terwijl het vorige systeem Facebook en
     * Instagram apart hield. Maanden vergelijken kan dus alleen met deze drie samen.
     */
    public const SOCIAL_KEYS = ['facebook', 'instagram', 'social_media'];

    /** Namen uit het vorige systeem die nu anders heten. */
    private const LEGACY_KEYS = ['friends' => 'recommended_by_friend', 'front' => 'facade'];

    /** @return list<string> sleutels uit LABELS, elk hoogstens één keer */
    public static function fromStats(?array $stats): array
    {
        $legacy = array_map(
            fn (string $key) => self::LEGACY_KEYS[trim($key)] ?? trim($key),
            explode(',', (string) ($stats['legacy_source'] ?? ''))
        );

        return array_values(array_filter(
            array_keys(self::LABELS),
            fn (string $key) => ! empty($stats[$key]) || in_array($key, $legacy, true)
        ));
    }

    /**
     * @param iterable<array{date: string, stats: ?array}> $primary
     * @param iterable<array{date: string, stats: ?array}>|null $comparison
     */
    public static function report(iterable $primary, ?iterable $comparison, CarbonInterface $start, CarbonInterface $end): array
    {
        $total = self::emptyCount();
        $months = [];
        $last = $end->format('Y-m');

        for ($month = CarbonImmutable::parse($start->format('Y-m-01')); $month->format('Y-m') <= $last; $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = self::emptyCount();
        }

        foreach ($primary as $row) {
            self::add($total, $row['stats']);
            self::add($months[substr($row['date'], 0, 7)], $row['stats']);
        }

        $compare = null;

        if ($comparison !== null) {
            $compare = self::emptyCount();

            foreach ($comparison as $row) {
                self::add($compare, $row['stats']);
            }
        }

        $rows = [];

        foreach (self::LABELS as $key => $label) {
            if ($total['sources'][$key] > 0 || ($compare['sources'][$key] ?? 0) > 0) {
                $rows[] = ['key' => $key, 'label' => $label];
            }
        }

        usort($rows, fn (array $a, array $b) => $total['sources'][$b['key']] <=> $total['sources'][$a['key']]);

        return [
            'rows' => $rows,
            'primary' => $total,
            'comparison' => $compare,
            'months' => array_map(fn (string $month) => ['month' => $month] + $months[$month], array_keys($months)),
        ];
    }

    private static function emptyCount(): array
    {
        return ['total' => 0, 'answered' => 0, 'returning' => 0, 'social' => 0, 'sources' => array_fill_keys(array_keys(self::LABELS), 0)];
    }

    private static function add(array &$count, ?array $stats): void
    {
        $sources = self::fromStats($stats);

        $count['total']++;
        $count['answered'] += $sources ? 1 : 0;
        $count['returning'] += ! empty($stats['already_visited']) ? 1 : 0;
        $count['social'] += array_intersect(self::SOCIAL_KEYS, $sources) ? 1 : 0;

        foreach ($sources as $key) {
            $count['sources'][$key]++;
        }
    }
}
