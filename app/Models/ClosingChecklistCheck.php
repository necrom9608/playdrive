<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Eén punt binnen een afsluitronde: wie vinkte het af en wanneer. */
class ClosingChecklistCheck extends Model
{
    protected $fillable = [
        'closing_checklist_id', 'item_id', 'label', 'description', 'sort_order', 'checked_by', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(ClosingChecklist::class, 'closing_checklist_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function toPublicArray(): array
    {
        return [
            'id'          => $this->id,
            'label'       => $this->label,
            'description' => $this->description,
            'checked'     => $this->checked_at !== null,
            'checked_at'  => $this->checked_at?->toIso8601String(),
            'checked_by'  => $this->checked_at ? $this->checkedBy?->name : null,
        ];
    }
}
