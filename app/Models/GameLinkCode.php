<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Koppelcode die een spel op het scherm toont; de speler bevestigt ze in de member app. */
class GameLinkCode extends Model
{
    public const PENDING   = 'pending';
    public const CONFIRMED = 'confirmed';
    public const DELIVERED = 'delivered';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'code', 'game', 'install_id', 'name', 'secret_hash', 'status',
        'account_id', 'token_encrypted', 'expires_at', 'confirmed_at',
    ];

    protected $hidden = ['secret_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'expires_at'   => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
