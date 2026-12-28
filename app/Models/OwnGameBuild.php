<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Versie van een eigen spel, per platform. */
class OwnGameBuild extends Model
{
    protected $fillable = ['own_game_id', 'build', 'platform', 'size', 'manifest_sha256', 'available', 'rejected_at'];

    protected function casts(): array
    {
        return [
            'build'       => 'integer',
            'size'        => 'integer',
            'available'   => 'boolean',
            'rejected_at' => 'datetime',
        ];
    }

    public function usable(): bool
    {
        return $this->available && $this->rejected_at === null;
    }
}
