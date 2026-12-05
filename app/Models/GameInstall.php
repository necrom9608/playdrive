<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Een pc die met een account in een spel is ingelogd. Het spel bewaart enkel het token; hier staat de hash. */
class GameInstall extends Model
{
    protected $fillable = ['account_id', 'game', 'install_id', 'name', 'token_hash', 'last_seen_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
