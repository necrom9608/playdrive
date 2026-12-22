<?php

namespace App\Http\Middleware;

use App\Models\EnergyMeter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticatie voor de kassa-app die op de achtergrond de energiemeter uitleest (ook als er
 * niemand ingelogd is). Bearer-token → energy_meters.token_hash (sha256).
 */
class AuthenticateEnergyReader
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = trim((string) $request->bearerToken());

        $meter = $token === '' ? null : EnergyMeter::query()
            ->where('token_hash', EnergyMeter::hashToken($token))
            ->first();

        if (! $meter) {
            return response()->json(['message' => 'Deze kassa leest de energiemeter niet (meer) uit.'], 401);
        }

        $request->attributes->set('energy_meter', $meter);

        return $next($request);
    }
}
