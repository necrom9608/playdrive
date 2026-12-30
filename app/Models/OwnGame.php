<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eigen spel dat via de server in de zaak op de toestellen komt. Zie App\Domain\Games\OwnGames. */
class OwnGame extends Model
{
    protected $fillable = ['tenant_id', 'key', 'name', 'auto_update', 'released_build', 'released_at', 'note', 'note_error'];

    protected $attributes = ['auto_update' => true];

    protected function casts(): array
    {
        return [
            'auto_update'    => 'boolean',
            'released_build' => 'integer',
            'released_at'    => 'datetime',
            'note_error'     => 'boolean',
        ];
    }

    public function builds(): HasMany
    {
        return $this->hasMany(OwnGameBuild::class)->orderByDesc('build');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(OwnGameDevice::class);
    }

    /**
     * Welke versie hoort op een toestel? De nieuwste die op de server staat en niet teruggedraaid is;
     * een gewoon toestel krijgt niets nieuwers dan de vrijgegeven versie. null = nog niets te installeren.
     * Enkel op de geladen relatie "builds".
     */
    public function targetFor(?string $platform, bool $test): ?OwnGameBuild
    {
        return $this->builds
            ->filter(fn (OwnGameBuild $b) => $b->platform === $platform && $b->usable()
                && ($test || ($this->released_build !== null && $b->build <= $this->released_build)))
            ->sortByDesc('build')
            ->first();
    }
}
