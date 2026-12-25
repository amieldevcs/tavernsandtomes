<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndSubclass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One extra class of a multiclassed character (see the migration for why the starting class
// isn't in this table).
class CharacterMulticlass extends Model
{
    // character_id is NOT fillable: rows are only made through $character->multiclasses().
    protected $fillable = ['class_id', 'subclass_id', 'level'];

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function dndClass(): BelongsTo
    {
        return $this->belongsTo(DndClass::class, 'class_id', 'class_id');
    }

    public function subclass(): BelongsTo
    {
        return $this->belongsTo(DndSubclass::class, 'subclass_id', 'subclass_id');
    }
}
