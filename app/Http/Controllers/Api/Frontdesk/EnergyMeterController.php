<?php

namespace App\Http\Controllers\Api\Frontdesk;

use App\Http\Controllers\Controller;
use App\Models\EnergyMeter;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Energiemeter (HomeWizard P1) aan een kassa toewijzen. Eén kassa leest de meter uit; een andere
 * kassa toewijzen trekt het token van de vorige in.
 *
 *   GET  /energy/meter         {meter, latest: {at, power_w}}  (meter null = niet ingesteld)
 *   POST /energy/meter/claim   {reader_name}  → {meter, token}  (het token is enkel hier zichtbaar)
 */
class EnergyMeterController extends Controller
{
    public function show(CurrentTenant $currentTenant): JsonResponse
    {
        $meter = $this->meter($currentTenant);
        $latest = $meter?->readings()->orderByDesc('measured_at')->first();

        return response()->json([
            'meter'  => $meter?->toPublicArray(),
            'latest' => $latest ? ['at' => $latest->measured_at->toIso8601String(), 'power_w' => $latest->power_w] : null,
        ]);
    }

    public function claim(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        $meter = $this->meter($currentTenant);
        abort_unless($meter, 404, 'Stel de meter eerst in via de backoffice (Energie).');

        $data = $request->validate(['reader_name' => ['nullable', 'string', 'max:100']]);
        $token = Str::random(64);

        $meter->forceFill([
            'token_hash'   => EnergyMeter::hashToken($token),
            'reader_name'  => trim((string) ($data['reader_name'] ?? '')) ?: 'Kassa',
            'claimed_at'   => now(),
            'last_seen_at' => null,
            'last_error'   => null,
        ])->save();

        return response()->json(['meter' => $meter->toPublicArray(), 'token' => $token]);
    }

    private function meter(CurrentTenant $currentTenant): ?EnergyMeter
    {
        abort_unless($currentTenant->exists(), 404, 'Geen geldige tenant gevonden.');

        return EnergyMeter::query()->where('tenant_id', $currentTenant->id())->first();
    }
}
