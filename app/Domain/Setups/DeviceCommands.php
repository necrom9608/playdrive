<?php

namespace App\Domain\Setups;

use App\Models\VenueDevice;
use App\Models\VenueDeviceCommand;

/**
 * Bediening op afstand van een Playscope-pc of -tablet vanuit de backoffice.
 *
 *   backoffice  POST /api/backoffice/venue-devices/{id}/commands  → wachtrij (status pending)
 *   toestel     GET  /api/device/v1/commands   (elke 5 s)          → sent
 *   toestel     POST /api/device/v1/commands/{id}  {status, result} → done | failed
 *
 * Een opdracht die niet binnen EXPIRE_SECONDS opgehaald wordt (toestel offline), vervalt:
 * een pc die een uur later weer online komt, mag niet alsnog herstarten.
 */
final class DeviceCommands
{
    public const EXPIRE_SECONDS = 120;

    public const COMMANDS = [
        'stop_game'   => 'Game stoppen',
        'restart_app' => 'Playscope herstarten',
        'update_now'  => 'Update nu installeren',
        'message'     => 'Bericht tonen',
        'kiosk_off'   => 'Kioskmodus uit',
        'kiosk_on'    => 'Kioskmodus aan',
        'reboot'      => 'Pc herstarten',
        'shutdown'    => 'Pc uitzetten',
        // payload: { game_id, source, id (externe id), name } — vanuit de frontdesk (Zaal)
        'launch_game' => 'Game starten',
        // Tablet. payload set_url: { url } (ook bewaard als start_url van het toestel)
        'set_url'     => 'Pagina instellen',
        'reload'      => 'Pagina herladen',
        // payload: { brightness, idle_brightness, volume, off, set_volume? } — zie VenueDevice::tabletDisplay
        'display'     => 'Scherm, volume, aan of uit',
    ];

    /** Welke opdrachten elk type toestel begrijpt. */
    public const BY_TYPE = [
        'playscope' => ['stop_game', 'restart_app', 'update_now', 'message', 'kiosk_off', 'kiosk_on', 'reboot', 'shutdown', 'launch_game'],
        'tablet'    => ['set_url', 'reload', 'message', 'restart_app', 'update_now', 'kiosk_off', 'kiosk_on', 'reboot', 'display'],
    ];

    /** @return string[] */
    public static function allowedFor(?string $type): array
    {
        return self::BY_TYPE[$type] ?? [];
    }

    public static function label(string $command): string
    {
        return self::COMMANDS[$command] ?? $command;
    }

    /** Opdracht in de wachtrij zetten (backoffice of frontdesk). */
    public static function queue(VenueDevice $device, string $command, ?array $payload = null, ?int $userId = null): VenueDeviceCommand
    {
        return VenueDeviceCommand::create([
            'tenant_id'       => $device->tenant_id,
            'venue_device_id' => $device->id,
            'command'         => $command,
            'payload'         => $payload,
            'status'          => 'pending',
            'created_by'      => $userId,
        ]);
    }

    /** Openstaande opdrachten voor het toestel; oude worden eerst op "expired" gezet. */
    public static function takePending(VenueDevice $device): array
    {
        VenueDeviceCommand::query()
            ->where('venue_device_id', $device->id)
            ->where('status', 'pending')
            ->where('created_at', '<', now()->subSeconds(self::EXPIRE_SECONDS))
            ->update(['status' => 'expired', 'result' => 'Toestel was niet bereikbaar.', 'updated_at' => now()]);

        $commands = VenueDeviceCommand::query()
            ->where('venue_device_id', $device->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit(10)
            ->get();

        if ($commands->isNotEmpty()) {
            VenueDeviceCommand::query()
                ->whereIn('id', $commands->pluck('id'))
                ->where('status', 'pending')
                ->update(['status' => 'sent', 'sent_at' => now(), 'updated_at' => now()]);
        }

        return $commands->map(fn (VenueDeviceCommand $c) => $c->toDeviceArray())->values()->all();
    }
}
