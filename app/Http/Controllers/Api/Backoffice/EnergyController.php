<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Energy\EnergyUsage;
use App\Http\Controllers\Controller;
use App\Models\EnergyMeter;
use App\Models\EnergyReading;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Backoffice → Energie: verbruik nu, het verloop van een dag en het verbruik per dag.
 *
 *   GET    /energy                meter + laatste meting
 *   PUT    /energy/meter          {host, warn_above_w?, alarm_above_w?}  meter instellen (grenzen voor de frontdesk: waarschuwing
 *                                 en alarm met geluid, null = geen)
 *   DELETE /energy/meter/reader   kassa loskoppelen (metingen blijven bewaard)
 *   GET    /energy/day?date=      gemiddeld vermogen per 5 minuten
 *   GET    /energy/days?from=&to= verbruik per dag (max. 400 dagen)
 */
class EnergyController extends Controller
{
    private const MAX_DAYS = 400;

    public function show(CurrentTenant $currentTenant): JsonResponse
    {
        $meter = $this->meter($currentTenant);
        $latest = $meter ? EnergyReading::query()->where('energy_meter_id', $meter->id)->orderByDesc('measured_at')->first() : null;

        return response()->json([
            'meter'  => $meter?->toPublicArray(),
            'latest' => $latest ? [
                'at'         => $latest->measured_at->toIso8601String(),
                'power_w'    => $latest->power_w,
                'import_kwh' => $latest->import_kwh,
                'gas_m3'     => $latest->gas_m3,
                'gas_at'     => $latest->gas_at?->toIso8601String(),
            ] : null,
        ]);
    }

    public function updateMeter(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        $data = $request->validate([
            'host'         => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'warn_above_w' => ['sometimes', 'nullable', 'integer', 'min:100', 'max:1000000'],
            'alarm_above_w' => ['sometimes', 'nullable', 'integer', 'min:100', 'max:1000000'],
        ], [
            'host.regex' => 'Geef een IP-adres (bv. 192.168.1.60) of hostnaam in, zonder http:// of poort.',
            'warn_above_w.*' => 'Geef een grens van minstens 0,1 kW in, of laat het veld leeg.',
            'alarm_above_w.*' => 'Geef een alarmgrens van minstens 0,1 kW in, of laat het veld leeg.',
        ]);

        $meter = EnergyMeter::query()->firstOrNew(['tenant_id' => $currentTenant->id()])->fill($data);
        if ($meter->warn_above_w !== null && $meter->alarm_above_w !== null && $meter->alarm_above_w <= $meter->warn_above_w) {
            throw ValidationException::withMessages(['alarm_above_w' => 'De alarmgrens moet hoger zijn dan de grens voor de waarschuwing.']);
        }
        $meter->save();

        return response()->json(['meter' => $meter->toPublicArray()]);
    }

    public function releaseReader(CurrentTenant $currentTenant): JsonResponse
    {
        $meter = $this->meter($currentTenant);
        abort_unless($meter, 404, 'Er is nog geen meter ingesteld.');
        $meter->forceFill(['token_hash' => null, 'claimed_at' => null, 'last_error' => null])->save();

        return response()->json(['meter' => $meter->toPublicArray()]);
    }

    public function day(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $meter = $this->meter($currentTenant);

        return response()->json([
            'date'         => $data['date'],
            'starts_at'    => Carbon::parse($data['date'], EnergyUsage::TIMEZONE)->getTimestamp(),
            'ends_at'      => Carbon::parse($data['date'], EnergyUsage::TIMEZONE)->addDay()->getTimestamp(),
            'step_seconds' => EnergyUsage::CHART_STEP_MINUTES * 60,
            'points'       => $meter ? EnergyUsage::curve($meter, $data['date']) : [],
            'totals'       => $meter ? (EnergyUsage::days($meter, $data['date'], $data['date'])[0] ?? null) : null,
        ]);
    }

    public function days(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        abort_if(Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) > self::MAX_DAYS, 422, 'Kies een periode van maximaal ' . self::MAX_DAYS . ' dagen.');
        $meter = $this->meter($currentTenant);

        return response()->json(['days' => $meter ? EnergyUsage::days($meter, $data['from'], $data['to']) : []]);
    }

    private function meter(CurrentTenant $currentTenant): ?EnergyMeter
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        return EnergyMeter::query()->where('tenant_id', $currentTenant->id())->first();
    }
}
