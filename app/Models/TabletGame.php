<?php

namespace App\Models;

use App\Domain\Games\TabletGameArtwork;
use Illuminate\Database\Eloquent\Model;

/**
 * Game voor de Playscope-tablets van een venue: naam + url-sjabloon (zie App\Domain\Setups\TabletLaunch).
 */
class TabletGame extends Model
{
    /** Schermstand van de tablets. Het wachtscherm is altijd liggend. */
    public const ORIENTATIONS = ['landscape', 'portrait'];

    protected $fillable = ['tenant_id', 'name', 'url', 'orientation', 'default_room', 'rooms', 'sort'];

    protected $casts = [
        'tenant_id' => 'integer',
        'sort'      => 'integer',
        'rooms'     => 'array',
    ];

    public function needsRoom(): bool
    {
        return str_contains($this->url, '{room}');
    }

    public function usesSeat(): bool
    {
        return str_contains($this->url, '{seat}');
    }

    /** Vaste kamer per pc (rooms: id van de pc → code)? Null = de game kent geen pc's (ORBLES). */
    public function perPc(): bool
    {
        return $this->needsRoom() && $this->rooms !== null;
    }

    /** Hoort deze pagina bij de game? (zelfde domein: de rest van de url hangt af van kamer en stoel) */
    public function matches(?string $url): bool
    {
        $host = fn (?string $u) => preg_match('~^https?://([^/?#]+)~i', (string) $u, $m) ? strtolower($m[1]) : null;

        return $host($url) !== null && $host($url) === $host($this->url);
    }

    public function toPublicArray(): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'url'          => $this->url,
            'orientation'  => $this->orientation ?? 'landscape',
            'default_room' => $this->default_room,
            'per_pc'       => $this->perPc(),
            'rooms'        => $this->rooms === null ? null : (object) $this->rooms,
            'needs_room'   => $this->needsRoom(),
            'uses_seat'    => $this->usesSeat(),
            'sort'         => $this->sort,
            'logo_url'       => TabletGameArtwork::url($this, 'logo'),
            'background_url' => TabletGameArtwork::url($this, 'background'),
        ];
    }
}
