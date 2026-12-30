<?php

namespace App\Domain\Games;

use App\Models\ArcadeSource;
use App\Models\OwnGame;
use App\Models\OwnGameDevice;
use App\Models\VenueDevice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Eigen spellen op de toestellen (Speelplekken → Eigen spellen).
 *
 *   server in de zaak (spellen-sync) → reportServer(): welke versies klaarstaan; antwoord = wat moet blijven staan
 *   toestel (Playscope)              → reportDevice(): wat er staat en hoe het loopt; antwoord = wat er moet staan
 *   backoffice                       → setWanted, setAutoUpdate, setTestDevice, release, rollback, restore
 *
 * Een nieuwe versie wordt vanzelf vrijgegeven voor alle aangevinkte toestellen (auto_update). Staat dat uit
 * voor een spel, dan krijgt enkel het testtoestel ze en volgen de andere na release().
 *
 * PlayDrive kan de zaak niet bereiken: server en toestellen vragen het zelf (elke minuut).
 * Een spel verdwijnt enkel van een toestel als het hier uitdrukkelijk uitgevinkt is (wanted = false),
 * nooit omdat het in een antwoord ontbreekt.
 */
class OwnGames
{
    public const DEVICE_STATES = ['waiting', 'downloading', 'installing', 'installed', 'removing', 'error'];

    /** Server geldt als bereikbaar als hij binnen deze termijn nog iets meldde. */
    public const SERVER_ONLINE_SECONDS = 300;

    // ------------------------------------------------------------------ server in de zaak

    /** @return array<string, array<int, int>> per spel de versies die op de server moeten blijven staan */
    public function reportServer(ArcadeSource $source, array $data): array
    {
        $tenantId = (int) $source->tenant_id;

        DB::transaction(function () use ($source, $data, $tenantId) {
            $source->forceFill([
                'own_games' => [
                    'base_urls' => array_values($data['base_urls']),
                    'disk'      => $data['disk'] ?? null,
                    'version'   => $data['source']['version'] ?? null,
                ],
                'own_games_at' => now(),
            ])->save();

            $seen = [];
            foreach ($data['games'] as $item) {
                $game = OwnGame::query()->updateOrCreate(
                    ['tenant_id' => $tenantId, 'key' => $item['id']],
                    ['name' => $item['name'], 'note' => $item['note'] ?? null, 'note_error' => (bool) ($item['error'] ?? false)],
                );
                $seen[] = $game->id;

                $builds = $game->builds()->get()->keyBy(fn ($b) => "{$b->build}-{$b->platform}");
                foreach ($item['versions'] as $v) {
                    $row = $builds->pull("{$v['build']}-{$v['platform']}") ?? $game->builds()->make(['build' => $v['build'], 'platform' => $v['platform']]);
                    $row->fill(['size' => $v['size'], 'manifest_sha256' => $v['manifest_sha256'], 'available' => true]);
                    if ($row->isDirty() || ! $row->exists) {
                        $row->save();
                    }
                }
                // Staat niet meer op de server.
                $builds->where('available', true)->each(fn ($b) => $b->update(['available' => false]));
                $this->releaseLatest($game);
            }

            // Spel niet meer gekend door de server: niets meer te installeren, wat op de toestellen staat blijft.
            OwnGame::query()->where('tenant_id', $tenantId)->whereNotIn('id', $seen)->get()
                ->each(fn (OwnGame $g) => $g->builds()->where('available', true)->update(['available' => false]));
        });

        return $this->games($tenantId)
            ->mapWithKeys(fn (OwnGame $g) => [$g->key => $this->neededBuilds($g)])
            ->all();
    }

    /** Doelversies per platform, de vrijgegeven versie en wat nu op een toestel staat. */
    private function neededBuilds(OwnGame $game): array
    {
        $targets = collect(['linux', 'windows'])
            ->flatMap(fn ($p) => [$game->targetFor($p, true)?->build, $game->targetFor($p, false)?->build]);

        return $targets->push($game->released_build)
            ->merge($game->devices->where('wanted', true)->pluck('installed_build'))
            ->filter()->unique()->sort()->values()->all();
    }

    // ------------------------------------------------------------------ toestel

    public function reportDevice(VenueDevice $device, array $data): array
    {
        $device->forceFill([
            'own_games'    => ['disk' => $data['disk'] ?? null, 'ports_open' => $data['ports_open'] ?? null, 'platform' => $data['platform']],
            'own_games_at' => now(),
        ])->save();

        $games = $this->games((int) $device->tenant_id);
        $rows = OwnGameDevice::query()->where('venue_device_id', $device->id)->get()->keyBy('own_game_id');
        $reported = collect($data['games'])->keyBy('id');

        $install = [];
        $remove = [];
        foreach ($games as $game) {
            $row = $rows->get($game->id);
            if (! $row) {
                continue;   // niet via PlayDrive beheerd op dit toestel: afblijven
            }

            $r = $reported->get($game->key);
            if (! $row->wanted && ! ($r['build'] ?? null)) {
                $row->delete();   // verwijderd
                continue;
            }
            $row->fill([
                'installed_build' => $r['build'] ?? null,
                'state'           => $r['state'] ?? null,
                'progress'        => $r['progress'] ?? null,
                'message'         => $r['message'] ?? null,
            ]);
            if ($row->isDirty()) {
                $row->save();
            }

            if (! $row->wanted) {
                $remove[] = $game->key;
            } elseif ($target = $game->targetFor($data['platform'], $device->own_games_test)) {
                $install[] = [
                    'id'              => $game->key,
                    'name'            => $game->name,
                    'build'           => $target->build,
                    'size'            => $target->size,
                    'manifest_sha256' => $target->manifest_sha256,
                ];
            }
        }

        return [
            'base_urls' => $this->server((int) $device->tenant_id)?->own_games['base_urls'] ?? [],
            'install'   => $install,
            'remove'    => $remove,
        ];
    }

    // ------------------------------------------------------------------ backoffice

    public function overview(int $tenantId): array
    {
        $server = $this->server($tenantId);
        $devices = VenueDevice::query()->where('tenant_id', $tenantId)->where('type', 'playscope')->where('is_active', true)
            ->orderBy('name')->get();

        return [
            'server' => $server ? [
                'online'  => $server->own_games_at->gt(now()->subSeconds(self::SERVER_ONLINE_SECONDS)),
                'seen_at' => $server->own_games_at->toIso8601String(),
                'disk'    => $server->own_games['disk'] ?? null,
            ] : null,
            'devices' => $devices->map(fn (VenueDevice $d) => [
                'id'         => $d->id,
                'name'       => $d->name ?: "Toestel #{$d->id}",
                'online'     => $d->isOnline(),
                'platform'   => $d->platform,
                'test'       => (bool) $d->own_games_test,
                'supported'  => $d->own_games_at !== null,      // Playscope kent eigen spellen al
                'disk'       => $d->own_games['disk'] ?? null,
                'ports_open' => $d->own_games['ports_open'] ?? null,
            ])->values(),
            'games' => $this->games($tenantId)->map(fn (OwnGame $g) => $this->gamePayload($g, $devices))->values(),
        ];
    }

    private function gamePayload(OwnGame $game, Collection $devices): array
    {
        $rows = $game->devices->keyBy('venue_device_id');
        $usable = $game->builds->filter->usable();

        return [
            'id'             => $game->id,
            'key'            => $game->key,
            'name'           => $game->name,
            'note'           => $game->note,
            'note_error'     => $game->note_error,
            'auto_update'    => $game->auto_update,
            'released_build' => $game->released_build,
            'latest_build'   => $usable->max('build'),
            'can_rollback'   => $game->released_build !== null && $usable->where('build', '<', $game->released_build)->isNotEmpty(),
            'builds'         => $game->builds->where('available', true)->groupBy('build')->map(fn ($bs, $build) => [
                'build'     => (int) $build,
                'platforms' => $bs->pluck('platform')->sort()->values(),
                'size'      => $bs->max('size'),
                'rejected'  => $bs->contains(fn ($b) => $b->rejected_at !== null),
                'since'     => $bs->min('created_at')?->toIso8601String(),
            ])->sortByDesc('build')->values(),
            'devices'        => $devices->map(function (VenueDevice $d) use ($game, $rows) {
                $row = $rows->get($d->id);

                return [
                    'device_id'       => $d->id,
                    'possible'        => $game->builds->isEmpty() || $game->builds->contains('platform', $d->platform),
                    'wanted'          => (bool) $row?->wanted,
                    'removing'        => $row !== null && ! $row->wanted,
                    'installed_build' => $row?->installed_build,
                    'target_build'    => $row?->wanted ? $game->targetFor($d->platform, (bool) $d->own_games_test)?->build : null,
                    'state'           => $row?->state,
                    'progress'        => $row?->progress,
                    'message'         => $row?->message,
                ];
            })->values(),
        ];
    }

    public function setWanted(OwnGame $game, VenueDevice $device, bool $wanted): void
    {
        $row = OwnGameDevice::query()->firstOrNew(['own_game_id' => $game->id, 'venue_device_id' => $device->id]);
        if (! $wanted && ! $row->exists) {
            return;
        }
        $row->fill(['wanted' => $wanted, 'message' => null, 'progress' => null])->save();
    }

    /** Aan: nieuwe versies vanzelf naar alle toestellen. Uit: alles blijft op de versie die nu vrijgegeven is. */
    public function setAutoUpdate(OwnGame $game, bool $auto): void
    {
        $game->update(['auto_update' => $auto]);
        $this->releaseLatest($game);
    }

    /** Eén testtoestel per platform kan: elk toestel apart aan of uit. */
    public function setTestDevice(VenueDevice $device, bool $test): void
    {
        $device->forceFill(['own_games_test' => $test])->save();
    }

    /** De nieuwste versie naar alle toestellen. */
    public function release(OwnGame $game, int $build): void
    {
        $usable = $game->builds()->get()->filter->usable();
        if (! $usable->contains('build', $build)) {
            throw ValidationException::withMessages(['build' => "Build {$build} staat niet (meer) klaar op de server."]);
        }
        $game->update(['released_build' => $build, 'released_at' => now()]);
    }

    /** Terug naar een oudere versie: alles wat nieuwer is wordt overgeslagen, ook op het testtoestel. */
    public function rollback(OwnGame $game, int $build): void
    {
        $builds = $game->builds()->get();
        if (! $builds->filter->usable()->contains('build', $build)) {
            throw ValidationException::withMessages(['build' => "Build {$build} staat niet (meer) klaar op de server."]);
        }
        DB::transaction(function () use ($game, $build) {
            $game->builds()->where('build', '>', $build)->whereNull('rejected_at')->update(['rejected_at' => now()]);
            // Was deze oudere versie nog nooit vrijgegeven, dan blijft dat zo.
            if ($game->released_build !== null && $game->released_build > $build) {
                $game->update(['released_build' => $build, 'released_at' => now()]);
            }
        });
    }

    /** Een teruggedraaide versie toch weer gebruiken (zonder auto_update eerst enkel op het testtoestel). */
    public function restore(OwnGame $game, int $build): void
    {
        $game->builds()->where('build', $build)->update(['rejected_at' => null]);
        $this->releaseLatest($game);
    }

    /**
     * Met auto_update: de nieuwste bruikbare versie vrijgeven. Enkel vooruit: valt een versie even weg op
     * de server, dan blijft de vrijgave staan.
     */
    private function releaseLatest(OwnGame $game): void
    {
        $latest = $game->auto_update ? $game->builds()->get()->filter->usable()->max('build') : null;
        if ($latest !== null && $latest > (int) $game->released_build) {
            $game->update(['released_build' => $latest, 'released_at' => now()]);
        }
    }

    // ------------------------------------------------------------------

    private function games(int $tenantId): Collection
    {
        return OwnGame::query()->where('tenant_id', $tenantId)->with(['builds', 'devices'])->orderBy('name')->get();
    }

    private function server(int $tenantId): ?ArcadeSource
    {
        return ArcadeSource::query()->where('tenant_id', $tenantId)->where('is_active', true)
            ->whereNotNull('own_games_at')->latest('own_games_at')->first();
    }
}
