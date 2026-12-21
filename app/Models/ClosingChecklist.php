<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Eén afsluitronde ("Zaal sluiten") op een avond. */
class ClosingChecklist extends Model
{
    protected $fillable = [
        'tenant_id', 'business_date', 'started_by', 'started_at', 'completed_by', 'completed_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'started_at'    => 'datetime',
            'completed_at'  => 'datetime',
        ];
    }

    public function checks(): HasMany
    {
        return $this->hasMany(ClosingChecklistCheck::class)->orderBy('sort_order')->orderBy('id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function toPublicArray(): array
    {
        $this->loadMissing(['checks.checkedBy', 'startedBy', 'completedBy']);

        $checks = $this->checks;

        return [
            'id'             => $this->id,
            'business_date'  => $this->business_date?->toDateString(),
            'started_at'     => $this->started_at?->toIso8601String(),
            'started_by'     => $this->startedBy?->name,
            'completed_at'   => $this->completed_at?->toIso8601String(),
            'completed_by'   => $this->completedBy?->name,
            'notes'          => $this->notes,
            'checked_count'  => $checks->whereNotNull('checked_at')->count(),
            'total_count'    => $checks->count(),
            'checks'         => $checks->map(fn (ClosingChecklistCheck $c) => $c->toPublicArray())->values(),
        ];
    }
}
