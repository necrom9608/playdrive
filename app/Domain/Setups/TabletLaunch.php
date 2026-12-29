<?php

namespace App\Domain\Setups;

use App\Models\TabletGame;
use App\Models\VenueDevice;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Een game (of het wachtscherm) op meerdere Playscope-tablets tegelijk zetten.
 *
 * Het url-sjabloon van de game wordt per tablet ingevuld:
 *   {room}       kamercode (bv. GAME), in hoofdletters
 *   {seat}       stoelnummer 1, 2, 3 … in de volgorde van de toestelnamen
 *   {device}     naam van het toestel (url-gecodeerd)
 *   {device_id}  id van het toestel
 * Een game met een kamer per pc (TubeGames) heeft in de zaak één vaste kamer (default_room, GAME): de pc krijgt ze vanzelf.
 * Maak je die leeg bij "Games beheren", dan wordt de code per pc onthouden.
 * Elke tablet krijgt een set_url-opdracht (binnen ±5 s) en bewaart de pagina als start_url,
 * zodat hij er na een herstart of als hij offline was ook weer op staat. De schermstand van de game gaat mee.
 */
final class TabletLaunch
{
    /**
     * @param  Collection<int, VenueDevice>  $tablets
     * @return array<int, array{device_id:int, name:?string, seat:int, url:?string}>
     */
    public static function launch(?TabletGame $game, ?string $room, Collection $tablets, ?int $userId = null, ?VenueDevice $pc = null): array
    {
        $room = strtoupper(trim((string) $room));
        if ($game && $game->needsRoom() && $room === '') {
            throw ValidationException::withMessages(['room' => 'Geef de kamercode in.']);
        }

        if ($game && $room !== '' && $game->needsRoom() && ! $game->perPc() && $game->default_room !== $room) {
            $game->forceFill(['default_room' => $room])->save();   // volgende keer al ingevuld
        }

        if ($pc && $game?->perPc() && ! $game->default_room) {
            $rooms = array_filter($game->rooms, fn ($code) => $code !== $room);   // een code hoort bij één pc
            $game->forceFill(['rooms' => [$pc->id => $room] + $rooms])->save();
        }

        $sorted = $tablets->sortBy(fn (VenueDevice $d) => mb_strtolower((string) $d->name), SORT_NATURAL)->values();

        $out = [];
        foreach ($sorted as $i => $device) {
            $url = $game ? self::url($game->url, $room, $i + 1, $device) : null;
            $device->forceFill([
                'start_url'        => $url,
                'tablet_pc_id'     => $game ? $pc?->id : null,
                'tablet_game_id'   => $game?->id,
                'tablet_played_at' => null,
                'tablet_off_at'    => $game ? null : $device->tablet_off_at,   // een spel zet hem weer aan
            ])->save();
            DeviceCommands::queue($device, 'set_url', ['url' => $url, 'orientation' => $device->tabletOrientation()], $userId);
            $out[] = ['device_id' => $device->id, 'name' => $device->name, 'seat' => $i + 1, 'url' => $url];
        }

        return $out;
    }

    public static function url(string $template, string $room, int $seat, VenueDevice $device): string
    {
        return strtr($template, [
            '{room}'      => rawurlencode($room),
            '{seat}'      => (string) $seat,
            '{device}'    => rawurlencode((string) $device->name),
            '{device_id}' => (string) $device->id,
        ]);
    }
}
