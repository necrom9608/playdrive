<?php

namespace App\Http\Controllers\Api\Device;

use App\Domain\Setups\PlayscopeRelease;
use App\Domain\Setups\SetupTypes;
use App\Domain\Setups\TabletBoard;
use App\Domain\Setups\TabletRelease;
use App\Http\Controllers\Controller;
use App\Models\Setup;
use App\Models\VenueDevice;
use App\Support\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API voor gekoppelde toestellen (Bearer-token, middleware venue.device).
 *
 *   GET  /api/device/v1/me         → toestel, venue en gekoppelde speelplek
 *   POST /api/device/v1/heartbeat  → levensteken + huidige toestand (Playscope: welk spel)
 *
 * Beide geven ook `admin_pin` mee: de hash van de beheerpincode van de venue (of null).
 * Playscope bewaart die en controleert de code zelf (zie App\Domain\Setups\DeviceAdminPin).
 * De heartbeat van een Playscope-pc geeft ook `update`: de actieve Playscope-release als die
 * verschilt van de versie op de pc (zie App\Domain\Setups\PlayscopeRelease), anders null.
 * En `settings`: instellingen van dit toestel ({ idle_minutes }: game afsluiten na zoveel
 * minuten zonder input, 0 = uit; group_id: in een rotatiegroep → POST /rotation).
 * Een tablet krijgt als `update` de actieve tablet-release (App\Domain\Setups\TabletRelease).
 * Voor een tablet zijn de settings { start_url, allowed_hosts, orientation, brightness, idle_brightness, volume, off }
 * (zie VenueDevice::deviceSettings).
 * Een tablet stuurt ook state.url (de getoonde pagina) en telemetry { battery, charging, wifi_rssi, brightness,
 * volume, volume_set (het volume dat PlayDrive het laatst vroeg), off (slaapt hij?), woken (hier zelf aangezet) }.
 */
class DeviceController extends Controller
{
    public function me(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        /** @var VenueDevice $device */
        $device = $request->attributes->get('venue_device');
        $device->load('setup');

        return response()->json($this->payload($device, $currentTenant));
    }

    public function heartbeat(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        /** @var VenueDevice $device */
        $device = $request->attributes->get('venue_device');

        $data = $request->validate([
            'app_version'  => ['nullable', 'string', 'max:40'],
            'platform'     => ['nullable', 'string', 'max:40'],
            'hostname'     => ['nullable', 'string', 'max:100'],
            'state'        => ['nullable', 'array'],
            'state.status' => ['nullable', 'string', 'in:idle,playing,attract,admin'],
            'state.game'   => ['nullable', 'string', 'max:255'],
            'state.since'  => ['nullable', 'date'],
            'state.url'    => ['nullable', 'string', 'max:1000'],
            // Tablet: batterij, wifi, helderheid en volume (in procent).
            'telemetry'           => ['nullable', 'array'],
            'telemetry.battery'   => ['nullable', 'integer', 'min:0', 'max:100'],
            'telemetry.charging'  => ['nullable', 'boolean'],
            'telemetry.wifi_rssi' => ['nullable', 'integer', 'min:-127', 'max:0'],
            'telemetry.brightness' => ['nullable', 'integer', 'min:0', 'max:100'],
            'telemetry.volume'     => ['nullable', 'integer', 'min:0', 'max:100'],
            'telemetry.volume_set' => ['nullable', 'integer', 'min:0', 'max:100'],
            'telemetry.off'        => ['nullable', 'boolean'],
            'telemetry.woken'      => ['nullable', 'integer', 'min:0'],
            // Controles van Playscope (zie migratie 2026_11_06_100000): enkel gekende sleutels.
            'checks'             => ['nullable', 'array'],
            'checks.input_group' => ['nullable', 'boolean'],
        ]);

        $fill = array_filter([
            'app_version' => $data['app_version'] ?? null,
            'platform'    => $data['platform'] ?? null,
            'hostname'    => $data['hostname'] ?? null,
        ], fn ($v) => $v !== null);

        if (array_key_exists('state', $data)) {
            $fill['state'] = $data['state'] ? array_intersect_key($data['state'], array_flip(['status', 'game', 'since', 'url'])) : null;
            $fill['state_updated_at'] = now();
        }

        if (array_key_exists('checks', $data)) {
            $fill['checks'] = $data['checks'] ? array_intersect_key($data['checks'], array_flip(['input_group'])) : null;
        }

        if (array_key_exists('telemetry', $data)) {
            $fill['telemetry'] = $data['telemetry'] ? array_intersect_key($data['telemetry'], array_flip(['battery', 'charging', 'wifi_rssi', 'brightness', 'volume', 'volume_set', 'off'])) : null;
        }

        $before = $device->type === 'playscope' ? TabletBoard::playing($device) : null;
        if ($fill) {
            $device->forceFill($fill)->save();
        }

        // Tablets volgen de game op hun pc: stopt ze, dan gaan ze terug naar het wachtscherm.
        if ($device->type === 'playscope') {
            TabletBoard::pcReported($device, $before);
        } elseif ($device->type === 'tablet') {
            TabletBoard::settle($device);
            TabletBoard::switchedOn($device, $data['telemetry']['woken'] ?? null);
        }

        $device->load('setup');

        return response()->json([
            'ok'          => true,
            'server_time' => now()->toIso8601String(),
            'setup'       => $device->setup ? $this->setupPayload($device->setup) : null,
            'admin_pin'   => $currentTenant->tenant?->device_admin_pin,
            'update'      => match ($device->type) {
                'playscope' => PlayscopeRelease::updateFor($device->app_version, $device->platform),
                'tablet'    => TabletRelease::updateFor($device->app_version),
                default     => null,
            },
            'settings'    => $device->deviceSettings(),
        ]);
    }

    private function payload(VenueDevice $device, CurrentTenant $currentTenant): array
    {
        $tenant = $currentTenant->tenant;

        return [
            'device' => $device->toPublicArray(),
            'tenant' => [
                'id'           => $tenant?->id,
                'display_name' => $tenant?->display_name,
                'logo_url'     => $tenant?->logo_url,
            ],
            'setup'  => $device->setup ? $this->setupPayload($device->setup) : null,
            'admin_pin' => $tenant?->device_admin_pin,
            'settings'  => $device->deviceSettings(),
        ];
    }

    private function setupPayload(Setup $setup): array
    {
        return [
            'id'          => $setup->id,
            'name'        => $setup->name,
            'type'        => $setup->type,
            'type_label'  => SetupTypes::label($setup->type),
            'zone'        => $setup->zone,
            'games'       => $setup->games ?? [],
            'max_players' => $setup->max_players,
            'status'      => $setup->status,
            'qr_code'     => $setup->qr_code,
            'qr_url'      => $setup->qrUrl(),
        ];
    }
}
