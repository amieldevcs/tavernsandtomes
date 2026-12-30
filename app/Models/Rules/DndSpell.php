<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A spell in one ruleset. Imported by php artisan dnd:sync-rules.
class DndSpell extends Model
{
    protected $table = 'dnd_spells';
    protected $primaryKey = 'spell_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'concentration' => 'boolean',
            'ritual' => 'boolean',
            'damage' => 'array',
        ];
    }

    public function damageType(): BelongsTo
    {
        return $this->belongsTo(DndDamageType::class, 'damage_type_id', 'damage_type_id');
    }

    // The subclasses (and classes) that give this spell by themselves.
    public function grants(): HasMany
    {
        return $this->hasMany(DndSpellGrant::class, 'spell_id', 'spell_id');
    }

    // The classes whose spell list has this spell (pivot table dnd_class_spells).
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(DndClass::class, 'dnd_class_spells', 'spell_id', 'class_id');
    }
}
