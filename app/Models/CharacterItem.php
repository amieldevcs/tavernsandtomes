<?php

namespace App\Models;

use App\Models\Rules\DndItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Something a character owns.
class CharacterItem extends Model
{
    // character_id is NOT fillable: rows are only made through $character->items().
    protected $fillable = ['item_id', 'quantity', 'is_equipped'];

    protected function casts(): array
    {
        return ['is_equipped' => 'boolean'];
    }

    // The catalog item: its name and numbers.
    public function item(): BelongsTo
    {
        return $this->belongsTo(DndItem::class, 'item_id', 'item_id');
    }
}
