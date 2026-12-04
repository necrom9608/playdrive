<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Game voor de Playscope-tablets van een venue: naam + url-sjabloon (zie App\Domain\Setups\TabletLaunch).
 */
class TabletGame extends Model
{
    protected $fillable = ['tenant_id', 'name', 'url', 'default_room', 'sort'];

    protected $casts = [
        'tenant_id' => 'integer',
        'sort'      => 'integer',
    ];

    public function needsRoom(): bool
    {
        return str_contains($this->url, '{room}');
    }

    public function usesSeat(): bool
    {
        return str_contains($this->url, '{seat}');
    }

    public function toPublicArray(): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'url'          => $this->url,
            'default_room' => $this->default_room,
            'needs_room'   => $this->needsRoom(),
            'uses_seat'    => $this->usesSeat(),
            'sort'         => $this->sort,
        ];
    }
}
