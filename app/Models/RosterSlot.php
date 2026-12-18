<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eén slot van het algemene rooster = de "vraag" voor een season_key x weekdag:
 * tijd, rol, gewenst aantal, staand commentaar. Standaard-invullers hangen er
 * via roster_slot_defaults onder.
 *
 * Begin en einde kunnen vast zijn (starts_at/ends_at) of relatief aan de
 * openingsuren van die dag: anchor 'open' of 'close' + offset in minuten.
 * starts_at/ends_at zijn dan de terugval voor dagen zonder openingsuren.
 */
class RosterSlot extends Model
{
    public const ANCHOR_FIXED = 'fixed';
    public const ANCHOR_OPEN  = 'open';
    public const ANCHOR_CLOSE = 'close';
    public const ANCHORS      = [self::ANCHOR_FIXED, self::ANCHOR_OPEN, self::ANCHOR_CLOSE];

    protected $fillable = [
        'tenant_id', 'season_key', 'weekday', 'role_id',
        'starts_at', 'ends_at', 'start_anchor', 'start_offset', 'end_anchor', 'end_offset',
        'desired_count', 'comment', 'sort_order',
    ];

    protected $casts = [
        'weekday'       => 'integer',
        'desired_count' => 'integer',
        'sort_order'    => 'integer',
        'start_offset'  => 'integer',
        'end_offset'    => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(RosterRole::class, 'role_id');
    }

    public function defaults(): HasMany
    {
        return $this->hasMany(RosterSlotDefault::class, 'slot_id');
    }

    public function isRelative(): bool
    {
        return ($this->start_anchor ?: self::ANCHOR_FIXED) !== self::ANCHOR_FIXED
            || ($this->end_anchor ?: self::ANCHOR_FIXED) !== self::ANCHOR_FIXED;
    }

    /**
     * Begin- en eindtijd ('H:i:s') voor een dag met deze openingsuren.
     * $opening: ['is_open' => bool, 'from' => 'H:i'|null, 'until' => 'H:i'|null] of null.
     * Zonder (open) openingsuren gelden de vaste tijden.
     */
    public function timesFor(?array $opening): array
    {
        $start = (string) $this->starts_at;
        $end   = (string) $this->ends_at;

        if (! $this->isRelative() || ! $opening || empty($opening['is_open']) || ! $opening['from'] || ! $opening['until']) {
            return [$start, $end];
        }

        return [
            self::resolve($this->start_anchor, (int) $this->start_offset, $start, $opening),
            self::resolve($this->end_anchor, (int) $this->end_offset, $end, $opening),
        ];
    }

    private static function resolve(?string $anchor, int $offset, string $fixed, array $opening): string
    {
        $base = match ($anchor) {
            self::ANCHOR_OPEN  => $opening['from'],
            self::ANCHOR_CLOSE => $opening['until'],
            default            => null,
        };
        if ($base === null) {
            return $fixed;
        }

        [$h, $m] = array_map('intval', array_pad(explode(':', $base), 2, 0));
        $mins = (($h * 60 + $m + $offset) % 1440 + 1440) % 1440;

        return sprintf('%02d:%02d:00', intdiv($mins, 60), $mins % 60);
    }
}
