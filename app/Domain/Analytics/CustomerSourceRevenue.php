<?php

namespace App\Domain\Analytics;

/**
 * Wat reservaties opbrachten, volgens het kanaal waarlangs de klant ons vond.
 *
 * Omzet = betaalde bonnen die aan de reservatie hangen, na terugbetaling en inclusief btw. Een
 * reservatie zonder betaalde bon heeft revenue null. Oude Loyverse-verkopen hangen niet aan een
 * reservatie en komen hier dus niet in voor.
 */
final class CustomerSourceRevenue
{
    /** Elke reservatie zit in precies één groep, dus de groepen tellen samen op tot het totaal. */
    public const GROUPS = [
        'social_only' => 'Enkel sociale media',
        'social_mixed' => 'Sociale media en nog een ander kanaal',
        'other' => 'Enkel andere kanalen',
        'returning_only' => 'Enkel "al eens geweest"',
        'unknown' => 'Geen antwoord',
    ];

    /** @param iterable<array{date: string, stats: ?array, revenue: ?float}> $reservations */
    public static function report(iterable $reservations): array
    {
        $all = $social = [];
        $groups = array_fill_keys(array_keys(self::GROUPS), []);
        $channels = array_fill_keys(array_keys(CustomerSources::LABELS), []);
        $months = [];

        foreach ($reservations as $row) {
            $sources = CustomerSources::fromStats($row['stats']);
            $group = self::group($sources, ! empty($row['stats']['already_visited']));
            $isSocial = in_array($group, ['social_only', 'social_mixed'], true);

            $all[] = $row['revenue'];
            $groups[$group][] = $row['revenue'];

            foreach ($sources as $key) {
                $channels[$key][] = $row['revenue'];
            }

            if ($isSocial) {
                $social[] = $row['revenue'];
                $month = substr($row['date'], 0, 7);
                $months[$month] = round(($months[$month] ?? 0) + ($row['revenue'] ?? 0), 2);
            }
        }

        $channels = array_filter($channels);
        uasort($channels, fn (array $a, array $b) => array_sum($b) <=> array_sum($a));

        return [
            'total' => self::summary($all),
            'social' => self::summary($social),
            'social_by_month' => (object) $months,
            'groups' => self::rows(array_filter($groups), self::GROUPS),
            'channels' => self::rows($channels, CustomerSources::LABELS),
        ];
    }

    private static function group(array $sources, bool $returning): string
    {
        $social = array_intersect($sources, CustomerSources::SOCIAL_KEYS);

        return match (true) {
            $social !== [] => count($social) === count($sources) ? 'social_only' : 'social_mixed',
            $sources !== [] => 'other',
            $returning => 'returning_only',
            default => 'unknown',
        };
    }

    private static function rows(array $lists, array $labels): array
    {
        return array_map(
            fn (string $key) => ['key' => $key, 'label' => $labels[$key]] + self::summary($lists[$key]),
            array_keys($lists)
        );
    }

    /**
     * Gemiddelde en mediaan over de reservaties met een betaalde bon.
     *
     * @param list<?float> $revenues
     */
    private static function summary(array $revenues): array
    {
        $paid = array_values(array_filter($revenues, fn (?float $revenue) => $revenue !== null));
        sort($paid);
        $count = count($paid);
        $middle = intdiv($count, 2);

        return [
            'reservations' => count($revenues),
            'paid' => $count,
            'revenue' => round(array_sum($paid), 2),
            'average' => $count ? round(array_sum($paid) / $count, 2) : null,
            'median' => $count ? round($count % 2 ? $paid[$middle] : ($paid[$middle - 1] + $paid[$middle]) / 2, 2) : null,
        ];
    }
}
