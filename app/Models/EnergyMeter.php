<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** HomeWizard P1-meter van een venue, op de achtergrond uitgelezen door één kassa-app (Tauri). */
class EnergyMeter extends Model
{
    /** Zo lang zonder contact met de kassa-app = geen metingen meer. */
    public const OFFLINE_AFTER_MINUTES = 5;

    protected $fillable = ['tenant_id', 'host', 'warn_above_w', 'alarm_above_w', 'token_hash', 'reader_name', 'claimed_at', 'last_seen_at', 'last_error'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'warn_above_w'  => 'integer',
            'alarm_above_w' => 'integer',
            'claimed_at'    => 'datetime',
            'last_seen_at'  => 'datetime',
        ];
    }

    public function readings(): HasMany
    {
        return $this->hasMany(EnergyReading::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** unclaimed: nog geen kassa · offline: kassa zwijgt · error: kassa bereikt de meter niet · ok */
    public function status(): string
    {
        return match (true) {
            $this->token_hash === null => 'unclaimed',
            $this->last_seen_at === null || $this->last_seen_at->lt(now()->subMinutes(self::OFFLINE_AFTER_MINUTES)) => 'offline',
            filled($this->last_error) => 'error',
            default => 'ok',
        };
    }

    public function toPublicArray(): array
    {
        return [
            'id'            => $this->id,
            'host'          => $this->host,
            'warn_above_w'  => $this->warn_above_w,
            'alarm_above_w' => $this->alarm_above_w,
            'reader_name'   => $this->token_hash ? $this->reader_name : null,
            'claimed_at'    => $this->token_hash ? $this->claimed_at?->toIso8601String() : null,
            'last_seen_at'  => $this->last_seen_at?->toIso8601String(),
            'last_error'    => $this->last_error,
            'status'        => $this->status(),
        ];
    }
}
