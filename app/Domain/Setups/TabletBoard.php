<?php

namespace App\Domain\Setups;

use App\Models\TabletGame;
use App\Models\VenueDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Tablets op een game zetten vanuit de backoffice, de frontdesk (Zaal) en de staff-app, en ze vanzelf
 * terug naar het wachtscherm sturen als het spel op hun pc stopt.
 *
 * Terugsturen: de pc meldt bij elke heartbeat wat er speelt (meteen bij een wijziging) → pcReported() houdt bij
 * wanneer de game van de tablet laatst liep. De tablet vraagt elke minuut zijn instellingen → settle() zet hem
 * op het wachtscherm als dat lang genoeg geleden is. Zolang de game nog niet gestart is, blijft hij wachten.
 *
 * Helderheid en volume: display() bewaart ze bij het toestel (een tablet die offline is krijgt ze later met zijn
 * heartbeat) en stuurt ze ook als opdracht, zodat het scherm binnen enkele seconden volgt.
 *
 * Uitzetten: power() zet tablet_off_at. De tablet gaat naar het wachtscherm, zet zijn scherm uit en slaapt. Aan de lader
 * volgt hij binnen enkele seconden, anders om de 10 minuten. Zet iemand hem zelf aan, dan meldt hij dat (switchedOn).
 */
final class TabletBoard
{
    /** Zo lang mag het spel weg zijn (herstart, ander programma) voor de tablet terug naar het wachtscherm gaat. */
    public const GONE_SECONDS = 30;

    /** Hoort PlayDrive niets meer van de pc, dan ligt het misschien aan het netwerk: langer wachten. */
    public const SILENT_SECONDS = 600;

    /** Alles wat het keuzevenster in de frontdesk en de staff-app nodig heeft. */
    public static function payload(int $tenantId): array
    {
        return [
            'games'   => self::games($tenantId)->map(fn (TabletGame $g) => $g->toPublicArray())->values(),
            'tablets' => self::tablets($tenantId),
            'pcs'     => self::pcs($tenantId)->orderBy('name')->get()->map(fn (VenueDevice $d) => [
                'id'      => $d->id,
                'name'    => $d->name,
                'online'  => $d->isOnline(),
                'playing' => self::playing($d),
            ])->values(),
        ];
    }

    /** Actieve tablets, met de game en de pc waar ze nu bij horen. */
    public static function tablets(int $tenantId): Collection
    {
        $games = self::games($tenantId);
        $updates = [];

        return self::pick($tenantId)
            ->sortBy(fn (VenueDevice $d) => mb_strtolower((string) $d->name), SORT_NATURAL)
            ->map(function (VenueDevice $d) use ($games, &$updates) {
                $game = $d->start_url === null ? null : ($games->firstWhere('id', $d->tablet_game_id)
                    ?? $games->first(fn (TabletGame $g) => self::host($g->url) === self::host($d->start_url)));
                $display = $d->tabletDisplay();
                $version = (string) $d->app_version;

                return [
                    'id'       => $d->id,
                    'name'     => $d->name,
                    'online'   => $d->tabletReachable(),
                    // off = gevraagd, asleep = de tablet meldt dat het zo is
                    'off'      => $d->tablet_off_at !== null,
                    'asleep'   => $d->tabletAsleep(),
                    'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                    'battery'  => $d->telemetry['battery'] ?? null,
                    'charging' => (bool) ($d->telemetry['charging'] ?? false),
                    'wifi_rssi' => $d->telemetry['wifi_rssi'] ?? null,
                    'pc_id'    => $d->tablet_pc_id,
                    // null = wachtscherm
                    'game'     => $d->start_url === null ? null : ($game?->name ?? 'Andere pagina'),
                    'game_id'  => $game?->id,
                    'app_version' => $d->app_version,
                    'update'   => ($updates[$version] ??= TabletRelease::updateFor($version)['version'] ?? false) ?: null,
                    // Een oudere app kent helderheid en volume niet: die volgt pas na zijn update.
                    'has_display' => $d->tabletHasDisplay(),
                    'brightness'  => $display['brightness'] ?? $d->telemetry['brightness'] ?? null,
                    'idle_brightness' => $display['idle_brightness'],
                    'auto_dim' => (bool) $d->tablet_auto_dim,
                    'volume'   => self::volume($d),
                ];
            })
            ->values();
    }

    /** Volume om te tonen: wat er gevraagd is tot de tablet volgde, daarna wat hij zelf meldt (volumeknoppen). */
    private static function volume(VenueDevice $d): ?int
    {
        $real = $d->telemetry['volume'] ?? null;
        $asked = $d->tablet_volume;
        // Android kent maar 15 stappen: 70 % gevraagd is 73 % gemeld.
        $changedOnTablet = ($d->telemetry['volume_set'] ?? null) === $asked && abs($real - $asked) > 4;

        return $asked === null || $changedOnTablet ? $real : $asked;
    }

    /**
     * Helderheid, volume en vanzelf dimmen: { device_ids[] (leeg = alle tablets), brightness?, volume?, auto_dim? }.
     */
    public static function display(Request $request, int $tenantId, ?int $userId = null): void
    {
        $data = $request->validate([
            'device_ids'   => ['nullable', 'array'],
            'device_ids.*' => ['integer'],
            'brightness'   => ['required_without_all:volume,auto_dim', 'integer', 'min:5', 'max:100'],
            'volume'       => ['integer', 'min:0', 'max:100'],
            'auto_dim'     => ['boolean'],
        ], ['brightness.required_without_all' => 'Kies een helderheid of een volume.']);

        $fill = [];
        if (isset($data['brightness'])) {
            $fill['tablet_brightness'] = (int) $data['brightness'];
        }
        if (isset($data['volume'])) {
            $fill['tablet_volume'] = (int) $data['volume'];
        }
        if (isset($data['auto_dim'])) {
            $fill['tablet_auto_dim'] = (bool) $data['auto_dim'];
        }

        foreach (self::pick($tenantId, $data['device_ids'] ?? []) as $tablet) {
            $tablet->forceFill($fill)->save();
            self::sendDisplay($tablet, $userId, isset($data['volume']) ? ['set_volume' => true] : []);
        }
    }

    /**
     * Opdracht voor de gekozen tablets die bereikbaar zijn: message, reload, reboot, of identify (naam op het scherm).
     *
     * @return int aantal tablets
     */
    public static function command(int $tenantId, array $deviceIds, string $command, ?array $payload = null, ?int $userId = null): int
    {
        $tablets = $deviceIds ? self::pick($tenantId, $deviceIds)->filter(fn (VenueDevice $d) => $d->isOnline()) : collect();
        if (in_array($command, ['identify', 'message'], true)) {
            $tablets = $tablets->filter(fn (VenueDevice $d) => $d->tablet_off_at === null);   // op een zwart scherm ziet niemand iets
        }
        abort_if($tablets->isEmpty(), 422, 'Geen van de gekozen tablets staat aan en is bereikbaar.');

        foreach ($tablets as $tablet) {
            // De naam tonen is een gewoon bericht: dat kent ook een tablet met een oudere app.
            $command === 'identify'
                ? DeviceCommands::queue($tablet, 'message', ['text' => $tablet->name ?: "Tablet {$tablet->id}", 'seconds' => 15], $userId)
                : DeviceCommands::queue($tablet, $command, $payload, $userId);
        }

        return $tablets->count();
    }

    /**
     * Tablets uit- of aanzetten: { device_ids[] (leeg = alle tablets), on }. Ook bij Zaal sluiten en Zaal openen.
     *
     * @return int aantal tablets dat verandert
     */
    public static function power(Request $request, int $tenantId, ?int $userId = null): int
    {
        $data = $request->validate([
            'device_ids'   => ['nullable', 'array'],
            'device_ids.*' => ['integer'],
            'on'           => ['required', 'boolean'],
        ]);
        $on = (bool) $data['on'];
        $tablets = self::pick($tenantId, $data['device_ids'] ?? [])
            ->filter(fn (VenueDevice $d) => ($d->tablet_off_at === null) !== $on);

        $tablets->each(fn (VenueDevice $d) => $d->forceFill(['tablet_off_at' => $on ? null : now()])->save());
        if (! $on) {
            TabletLaunch::launch(null, null, $tablets, $userId);
        }
        $tablets->each(fn (VenueDevice $d) => self::sendDisplay($d, $userId));

        return $tablets->count();
    }

    /** Heartbeat van een tablet: iemand zette hem zelf weer aan (woken = de off die hij toen had). */
    public static function switchedOn(VenueDevice $tablet, ?int $woken): void
    {
        if ($woken && $tablet->tablet_off_at?->getTimestamp() === $woken) {
            $tablet->forceFill(['tablet_off_at' => null])->save();
        }
    }

    /** set_volume: iemand koos het volume net, dus het wint van de volumeknoppen op de tablet. */
    private static function sendDisplay(VenueDevice $tablet, ?int $userId, array $extra = []): void
    {
        if ($tablet->isOnline() && $tablet->tabletHasDisplay()) {
            DeviceCommands::queue($tablet, 'display', $tablet->tabletDisplay() + $extra, $userId);
        }
    }

    /** Actieve tablets van de zaak; zonder id's allemaal. */
    private static function pick(int $tenantId, array $ids = []): Collection
    {
        return VenueDevice::query()
            ->where('tenant_id', $tenantId)
            ->where('type', 'tablet')
            ->where('is_active', true)
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->get();
    }

    /**
     * Verzoek uit een van de drie apps: { game_id (null = wachtscherm), room, device_ids[], pc_id }.
     *
     * @return array<int, array{device_id:int, name:?string, seat:int, url:?string}>
     */
    public static function launch(Request $request, int $tenantId, ?int $userId = null): array
    {
        $data = $request->validate([
            'game_id'      => ['nullable', 'integer'],
            'room'         => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9]*$/'],
            'pc_id'        => ['nullable', 'integer'],
            'device_ids'   => ['required', 'array', 'min:1'],
            'device_ids.*' => ['integer'],
        ], [
            'room.regex'          => 'De kamercode bestaat enkel uit letters en cijfers.',
            'device_ids.required' => 'Kies minstens één tablet.',
            'device_ids.min'      => 'Kies minstens één tablet.',
        ]);

        $game = empty($data['game_id']) ? null : TabletGame::where('tenant_id', $tenantId)->findOrFail($data['game_id']);
        $pc = empty($data['pc_id']) ? null : self::pcs($tenantId)->findOrFail($data['pc_id']);

        $tablets = self::pick($tenantId, $data['device_ids']);
        abort_if($tablets->isEmpty(), 422, 'Geen van de gekozen tablets is actief.');

        return TabletLaunch::launch($game, $data['room'] ?? null, $tablets, $userId, $pc);
    }

    /** Heartbeat van een pc: onthouden dat de game van zijn tablets loopt, of net gestopt is. */
    public static function pcReported(VenueDevice $pc, ?string $before): void
    {
        $now = self::playing($pc);
        if ($before === null && $now === null) {
            return;
        }

        $tablets = VenueDevice::query()
            ->where('tenant_id', $pc->tenant_id)
            ->where('tablet_pc_id', $pc->id)
            ->get(['id', 'tablet_game_id']);
        if ($tablets->isEmpty()) {
            return;
        }

        $games = TabletGame::query()->whereIn('id', $tablets->pluck('tablet_game_id')->filter()->unique())->get()
            ->filter(fn (TabletGame $g) => self::same($g->name, $before) || self::same($g->name, $now));
        VenueDevice::query()
            ->whereIn('id', $tablets->whereIn('tablet_game_id', $games->pluck('id'))->pluck('id'))
            ->update(['tablet_played_at' => now()]);
    }

    /** Heartbeat van een tablet: is het spel op zijn pc gestopt, dan terug naar het wachtscherm. */
    public static function settle(VenueDevice $tablet): void
    {
        if ($tablet->type !== 'tablet' || ! $tablet->tablet_pc_id || ! $tablet->tablet_played_at || $tablet->start_url === null) {
            return;
        }

        $game = TabletGame::find($tablet->tablet_game_id);
        $pc = VenueDevice::find($tablet->tablet_pc_id);
        // Game of pc verwijderd, of intussen een andere pagina ingesteld (backoffice → Bewerken): niets terugsturen.
        if (! $game || ! $pc || self::host($game->url) !== self::host($tablet->start_url)) {
            $tablet->forceFill(['tablet_pc_id' => null, 'tablet_game_id' => null, 'tablet_played_at' => null])->save();

            return;
        }

        if ($pc->isOnline() && self::same($game->name, self::playing($pc))) {
            return;
        }

        $wait = $pc->isOnline() ? self::GONE_SECONDS : self::SILENT_SECONDS;
        if ($tablet->tablet_played_at->lte(now()->subSeconds($wait))) {
            $tablet->forceFill(['start_url' => null, 'tablet_pc_id' => null, 'tablet_game_id' => null, 'tablet_played_at' => null])->save();
        }
    }

    /** Naam van de game die de pc het laatst meldde, of null. */
    public static function playing(VenueDevice $pc): ?string
    {
        return ($pc->state['status'] ?? null) === 'playing' ? ($pc->state['game'] ?? null) : null;
    }

    /** Playscope-pc's waar je tablets bij kan zetten. */
    public static function pcs(int $tenantId)
    {
        return VenueDevice::query()
            ->where('tenant_id', $tenantId)
            ->where('type', 'playscope')
            ->where('is_active', true);
    }

    private static function games(int $tenantId): Collection
    {
        return TabletGame::query()->where('tenant_id', $tenantId)->orderBy('sort')->orderBy('name')->get();
    }

    /** Dezelfde game? De naam in "Tablets bedienen" en die van Playscope mogen wat verschillen (Top Hat Derby / TOP HAT). */
    private static function same(?string $a, ?string $b): bool
    {
        [$a, $b] = array_map(fn ($s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $s)), [$a, $b]);

        return strlen($a) > 2 && strlen($b) > 2 && (str_contains($a, $b) || str_contains($b, $a));
    }

    private static function host(?string $url): ?string
    {
        return preg_match('~^https?://([^/?#]+)~i', (string) $url, $m) ? strtolower($m[1]) : null;
    }
}
