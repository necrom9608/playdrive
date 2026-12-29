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

        return VenueDevice::query()
            ->where('tenant_id', $tenantId)
            ->where('type', 'tablet')
            ->where('is_active', true)
            ->get()
            ->sortBy(fn (VenueDevice $d) => mb_strtolower((string) $d->name), SORT_NATURAL)
            ->map(fn (VenueDevice $d) => [
                'id'       => $d->id,
                'name'     => $d->name,
                'online'   => $d->isOnline(),
                'battery'  => $d->telemetry['battery'] ?? null,
                'charging' => (bool) ($d->telemetry['charging'] ?? false),
                'pc_id'    => $d->tablet_pc_id,
                // null = wachtscherm
                'game'     => $d->start_url === null ? null : (($games->firstWhere('id', $d->tablet_game_id)
                    ?? $games->first(fn (TabletGame $g) => self::host($g->url) === self::host($d->start_url)))?->name ?? 'Andere pagina'),
            ])
            ->values();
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

        $tablets = VenueDevice::query()
            ->where('tenant_id', $tenantId)
            ->where('type', 'tablet')
            ->where('is_active', true)
            ->whereIn('id', $data['device_ids'])
            ->get();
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
