<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Inwisselbare code voor een spel (bv. in de goodiebag van een verjaardagsfeestje). */
class GameVoucher extends Model
{
    protected $fillable = ['code', 'game', 'note', 'redeemed_by_account_id', 'redeemed_at', 'revoked_at'];

    protected function casts(): array
    {
        return [
            'redeemed_at' => 'datetime',
            'revoked_at'  => 'datetime',
        ];
    }

    public function redeemedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'redeemed_by_account_id');
    }

    public function status(): string
    {
        return match (true) {
            $this->revoked_at !== null  => 'revoked',
            $this->redeemed_at !== null => 'redeemed',
            default                     => 'open',
        };
    }
}
