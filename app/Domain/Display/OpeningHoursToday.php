<?php

namespace App\Domain\Display;

use App\Models\OpeningException;
use App\Models\OpeningHour;
use App\Models\RegionSeason;
use App\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * Openingsuren van één dag, zoals in Backoffice → Openingsuren ingesteld:
 *   1. een uitzondering op die datum wint altijd;
 *   2. anders het seizoen van de regio op die datum (hoogste prioriteit), met de uren van die weekdag;
 *   3. geen uren voor dat seizoen → de gewone uren ('regular').
 */
class OpeningHoursToday
{
    private const REGULAR = 'regular';

    public function __construct(private readonly Tenant $tenant)
    {
    }

    /** @return array{date:string, weekday:int, is_open:bool, from:?string, until:?string, label:?string} */
    public function forDate(CarbonImmutable $date): array
    {
        return $this->forRange($date, $date)[$date->toDateString()];
    }

    /**
     * Zelfde regels voor elke dag van een periode, met drie queries in totaal.
     *
     * @param list<array{key: string, start: string, end: string}> $extraSeasons enkel voor dagen waarop de regio geen seizoen heeft
     * @return array<string, array{date:string, weekday:int, is_open:bool, from:?string, until:?string, label:?string}>
     */
    public function forRange(CarbonImmutable $from, CarbonImmutable $until, array $extraSeasons = []): array
    {
        [$first, $last] = [$from->toDateString(), $until->toDateString()];

        $exceptions = OpeningException::query()
            ->where('tenant_id', $this->tenant->id)
            ->whereDate('date', '>=', $first)
            ->whereDate('date', '<=', $last)
            ->get()
            ->keyBy(fn (OpeningException $exception) => $exception->date->toDateString());

        $seasons = $this->tenant->region_code
            ? RegionSeason::query()
                ->where('region_code', $this->tenant->region_code)
                ->whereDate('date_from', '<=', $last)
                ->whereDate('date_until', '>=', $first)
                ->orderByDesc('priority')
                ->get()
                ->map(fn (RegionSeason $season) => [
                    'key'   => $season->season_key,
                    'start' => $season->date_from->toDateString(),
                    'end'   => $season->date_until->toDateString(),
                ])
                ->all()
            : [];
        $seasons = [...$seasons, ...$extraSeasons];

        $hours = OpeningHour::query()
            ->where('tenant_id', $this->tenant->id)
            ->get()
            ->keyBy(fn (OpeningHour $hour) => $hour->season_key.'|'.$hour->weekday);

        $days = [];
        for ($date = $from; $date->toDateString() <= $last; $date = $date->addDay()) {
            $day = $date->toDateString();
            $weekday = $date->dayOfWeekIso;
            $base = ['date' => $day, 'weekday' => $weekday, 'label' => null];

            if ($exception = $exceptions->get($day)) {
                $days[$day] = [...$base, ...$this->times($exception->is_open, $exception->open_from, $exception->open_until),
                    'label' => $exception->label ?: null];
                continue;
            }

            $season = collect($seasons)->first(fn (array $season) => $season['start'] <= $day && $season['end'] >= $day);
            $hour = $hours->get(($season['key'] ?? self::REGULAR).'|'.$weekday) ?? $hours->get(self::REGULAR.'|'.$weekday);

            $days[$day] = $hour
                ? [...$base, ...$this->times($hour->is_open, $hour->open_from, $hour->open_until)]
                : [...$base, 'is_open' => false, 'from' => null, 'until' => null];
        }

        return $days;
    }

    /** Vandaag + de eerstvolgende open dag daarna (max. 3 weken vooruit). */
    public function summary(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $this->forDate($now->startOfDay());

        $next = null;
        for ($i = 1; $i <= 21; $i++) {
            $day = $this->forDate($now->startOfDay()->addDays($i));
            if ($day['is_open']) {
                $next = $day;
                break;
            }
        }

        return ['today' => $today, 'next' => $next];
    }

    private function times(bool $isOpen, $from, $until): array
    {
        $from = $this->hm($from);
        $until = $this->hm($until);

        return [
            'is_open' => $isOpen && $from !== null && $until !== null,
            'from'    => $from,
            'until'   => $until,
        ];
    }

    private function hm($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return preg_match('/^(\d{1,2}):(\d{2})/', (string) $value, $m)
            ? str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2]
            : null;
    }
}
