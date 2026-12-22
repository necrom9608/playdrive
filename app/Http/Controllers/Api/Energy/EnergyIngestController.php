<?php

namespace App\Http\Controllers\Api\Energy;

use App\Domain\Energy\EnergyUsage;
use App\Http\Controllers\Controller;
use App\Models\EnergyMeter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Metingen van de kassa-app (desktop/src-tauri/src/commands/p1.rs), elke minuut.
 *
 *   POST /api/energy/v1/readings  {readings: [{at, power_w, import_kwh, export_kwh, gas_m3, gas_at}], error?}
 *     at      unix-tijd (seconden)
 *     gas_at  jjmmddUUMMSS, lokale tijd
 *     error   de kassa bereikt de meter niet
 *   → {ok, host}  host = het adres uit de backoffice, zo volgt de kassa een nieuw IP-adres vanzelf
 */
class EnergyIngestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var EnergyMeter $meter */
        $meter = $request->attributes->get('energy_meter');

        $data = $request->validate([
            'error'                 => ['nullable', 'string', 'max:500'],
            'readings'              => ['present', 'array', 'max:500'],
            'readings.*.at'         => ['required', 'integer', 'min:0'],
            'readings.*.power_w'    => ['nullable', 'numeric', 'between:-1000000,1000000'],
            'readings.*.import_kwh' => ['nullable', 'numeric', 'between:0,99999999'],
            'readings.*.export_kwh' => ['nullable', 'numeric', 'between:0,99999999'],
            'readings.*.gas_m3'     => ['nullable', 'numeric', 'between:0,99999999'],
            'readings.*.gas_at'     => ['nullable', 'string', 'max:20'],
        ]);

        $stored = EnergyUsage::store($meter, $data['readings']);

        $meter->forceFill([
            'last_seen_at' => now(),
            'last_error'   => filled($data['error'] ?? null) ? mb_substr($data['error'], 0, 255) : null,
        ])->save();

        return response()->json(['ok' => true, 'stored' => $stored, 'host' => $meter->host]);
    }
}
