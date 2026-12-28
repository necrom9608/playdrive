<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Eigen spel op een toestel: aangevinkt (wanted) of te verwijderen, en wat het toestel meldt. */
class OwnGameDevice extends Model
{
    protected $fillable = ['own_game_id', 'venue_device_id', 'wanted', 'installed_build', 'state', 'progress', 'message'];

    protected function casts(): array
    {
        return [
            'own_game_id'     => 'integer',
            'venue_device_id' => 'integer',
            'wanted'          => 'boolean',
            'installed_build' => 'integer',
            'progress'        => 'integer',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(OwnGame::class, 'own_game_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(VenueDevice::class, 'venue_device_id');
    }
}
