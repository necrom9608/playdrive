<?php

namespace App\Domain\Games;

use App\Models\TabletGame;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Logo en achtergrond van een tabletgame, voor de tegels in de frontdesk en de staff-app.
 *
 * Opgeladen in de backoffice (Tablets bedienen → Games beheren), bewaard op de disk "local" zoals de banners
 * van de Zaal en uitgeleverd via /media/tablet-games/{id}/{slot}. Een volledig adres mag ook (TubeGames).
 */
final class TabletGameArtwork
{
    public const SLOTS = ['logo', 'background'];

    public static function url(TabletGame $game, string $slot): ?string
    {
        $path = $game->{"{$slot}_path"};
        if (! $path || str_starts_with($path, 'https://')) {
            return $path ?: null;
        }

        return url("/media/tablet-games/{$game->id}/{$slot}") . '?v=' . substr(md5($path), 0, 10);
    }

    public static function store(TabletGame $game, string $slot, UploadedFile $file): bool
    {
        $info = @getimagesize($file->getRealPath());
        $ext = $info ? (GameArtwork::MIME_EXT[$info['mime'] ?? ''] ?? null) : null;
        if (! $ext || $info[0] < 32 || $info[1] < 16) {
            return false;
        }

        $path = sprintf('tablet-games/%d/%d-%s-%s.%s', $game->tenant_id, $game->id, $slot, Str::lower(Str::random(8)), $ext);
        if (! Storage::disk(GameArtwork::DISK)->put($path, (string) file_get_contents($file->getRealPath()))) {
            return false;
        }

        self::replace($game, $slot, $path);

        return true;
    }

    public static function remove(TabletGame $game, string $slot): void
    {
        self::replace($game, $slot, null);
    }

    private static function replace(TabletGame $game, string $slot, ?string $path): void
    {
        $old = $game->{"{$slot}_path"};
        $game->forceFill(["{$slot}_path" => $path])->save();
        if ($old && str_starts_with($old, 'tablet-games/')) {
            Storage::disk(GameArtwork::DISK)->delete($old);
        }
    }
}
