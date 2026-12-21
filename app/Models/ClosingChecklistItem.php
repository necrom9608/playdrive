<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Een punt van de afsluit-checklist (beheer in de backoffice). */
class ClosingChecklistItem extends Model
{
    public const DEFAULT_ITEMS = [
        'Afwas gedaan',
        'Popcornmachine uitgekuist',
        'Lichten uit, ook boven',
        'Verwarming uit',
        'Schuifdeur afgesloten',
        'Alarm opgezet',
    ];

    protected $fillable = ['tenant_id', 'label', 'description', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'is_active'  => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function toPublicArray(): array
    {
        return [
            'id'          => $this->id,
            'label'       => $this->label,
            'description' => $this->description,
            'is_active'   => (bool) $this->is_active,
            'sort_order'  => (int) $this->sort_order,
        ];
    }
}
