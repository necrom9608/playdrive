<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Een spel (zie config/games.php) in het bezit van een account. revoked_at gezet = afgenomen. */
class AccountGame extends Model
{
    public const SOURCE_MANUAL   = 'manual';
    public const SOURCE_VOUCHER  = 'voucher';
    public const SOURCE_PURCHASE = 'purchase';

    protected $fillable = ['account_id', 'game', 'source', 'source_ref', 'note', 'revoked_at'];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
