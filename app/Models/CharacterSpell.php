<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Rules\DndSpell;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A spell the player picked for one of the character's classes.
class CharacterSpell extends Model
{
    // character_id is NOT fillable: rows are only made through $character->spells().
    protected $fillable = ['class_id', 'spell_id', 'is_prepared'];

    protected function casts(): array
    {
        return ['is_prepared' => 'boolean'];
    }

    public function spell(): BelongsTo
    {
        return $this->belongsTo(DndSpell::class, 'spell_id', 'spell_id');
    }
}
