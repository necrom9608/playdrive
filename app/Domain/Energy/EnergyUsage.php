<?php

namespace App\Domain\Energy;

use App\Models\EnergyMeter;
use App\Models\EnergyReading;
use Illuminate\Support\Carbon;

/**
 * Metingen van de energiemeter bewaren en omrekenen naar verbruik.
 * Dagen zijn kalenderdagen in Belgische tijd; de tijdstippen zelf staan in UTC.
 */
class EnergyUsage
{
    public const TIMEZONE = 'Europe/Brussels';

    /** Grafiek van een dag: gemiddeld vermogen per zoveel minuten. */
    public const CHART_STEP_MINUTES = 5;

    /** @param array<int, array<string, mixed>> $readings gevalideerde metingen van de kassa-app */
    public static function store(EnergyMeter $meter, array $readings): int
    {
        $rows = [];
        foreach ($readings as $r) {
            $at = Carbon::createFromTimestampUTC((int) $r['at'])->startOfMinute();
            // Klok van de kassa-pc staat fout: niet bewaren, anders vervuilt het andere dagen.
            if ($at->gt(now()->addMinutes(10)) || $at->lt(now()->subDays(8))) {
                continue;
            }

            $rows[$at->getTimestamp()] = [
                'energy_meter_id' => $meter->id,
                'measured_at'     => $at->format('Y-m-d H:i:s'),
                'local_date'      => $at->copy()->setTimezone(self::TIMEZONE)->toDateString(),
                'power_w'         => isset($r['power_w']) ? (int) round((float) $r['power_w']) : null,
                'import_kwh'      => $r['import_kwh'] ?? null,
                'export_kwh'      => $r['export_kwh'] ?? null,
                'gas_m3'          => $r['gas_m3'] ?? null,
                'gas_at'          => self::parseGasTime($r['gas_at'] ?? null)?->format('Y-m-d H:i:s'),
            ];
        }

        // Dezelfde minuut opnieuw gestuurd (antwoord ging verloren): overschrijven, niet dubbel tellen.
        foreach (array_chunk(array_values($rows), 200) as $chunk) {
            EnergyReading::query()->upsert(
                $chunk,
                ['energy_meter_id', 'measured_at'],
                ['local_date', 'power_w', 'import_kwh', 'export_kwh', 'gas_m3', 'gas_at'],
            );
        }

        return count($rows);
    }

    /**
     * Verbruik per dag, oplopend. Dagen zonder metingen ontbreken.
     *
     * Verbruik = eerste stand van de volgende dag − eerste stand van de dag zelf. Ontbreekt de
     * volgende dag (vandaag, of een gat), dan de laatste stand van de dag.
     */
    public static function days(EnergyMeter $meter, string $from, string $to): array
    {
        $next = Carbon::parse($to)->addDay()->toDateString();

        $rows = EnergyReading::query()->toBase()
            ->where('energy_meter_id', $meter->id)
            ->where('local_date', '>=', $from)
            ->where('local_date', '<=', $next)
            ->groupBy('local_date')
            ->orderBy('local_date')
            ->selectRaw('local_date, COUNT(*) as n,
                MIN(import_kwh) as import_min, MAX(import_kwh) as import_max,
                MIN(export_kwh) as export_min, MAX(export_kwh) as export_max,
                MIN(gas_m3) as gas_min, MAX(gas_m3) as gas_max')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->local_date, 0, 10));

        $today = now()->setTimezone(self::TIMEZONE)->toDateString();
        $days = [];
        foreach ($rows as $date => $row) {
            if ($date > $to) {
                continue;
            }
            $start = Carbon::parse($date, self::TIMEZONE);
            $following = $rows->get($start->copy()->addDay()->toDateString());
            $used = function (string $key) use ($row, $following): ?float {
                $first = $row->{"{$key}_min"};
                $last = $following?->{"{$key}_min"} ?? $row->{"{$key}_max"};

                return $first === null || $last === null ? null : round(max(0, $last - $first), 3);
            };

            // Aantal verwachte minuten: een dag met zomer-/winteruur telt 23 of 25 uur.
            $end = $date === $today ? now() : $start->copy()->addDay();
            $expected = max(1, (int) floor(abs($start->diffInMinutes($end))));

            $days[] = [
                'date'       => $date,
                'import_kwh' => $used('import'),
                'export_kwh' => $used('export'),
                'gas_m3'     => $used('gas'),
                'coverage'   => min(100, (int) round($row->n / $expected * 100)),
            ];
        }

        return $days;
    }

    /** Verloop van één dag: gemiddeld vermogen per stap van 5 minuten; stappen zonder metingen ontbreken. */
    public static function curve(EnergyMeter $meter, string $date): array
    {
        $step = self::CHART_STEP_MINUTES * 60;

        return EnergyReading::query()->toBase()
            ->where('energy_meter_id', $meter->id)
            ->where('local_date', $date)
            ->whereNotNull('power_w')
            ->orderBy('measured_at')
            ->get(['measured_at', 'power_w'])
            ->groupBy(fn ($r) => intdiv(Carbon::parse($r->measured_at, 'UTC')->getTimestamp(), $step) * $step)
            ->map(fn ($group, $at) => ['at' => (int) $at, 'power_w' => (int) round($group->avg('power_w'))])
            ->values()
            ->all();
    }

    /** Tijdstip van de gasstand: jjmmddUUMMSS in lokale tijd (zo geeft de slimme meter het). */
    private static function parseGasTime(mixed $value): ?Carbon
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (strlen($digits) !== 12) {
            return null;
        }

        return Carbon::createFromFormat('ymdHis', $digits, self::TIMEZONE)?->utc();
    }
}
