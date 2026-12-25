<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Database\Factories\Rules\DndClassFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A D&D class (Wizard, Fighter...) in one ruleset. Global rules data: filled by the seeders,
// read by everyone, owned by no campaign. Called DndClass because "Class" is reserved in PHP.
#[UseFactory(DndClassFactory::class)]
class DndClass extends Model
{
    use HasFactory;

    protected $table = 'dnd_classes';
    protected $primaryKey = 'class_id';

    // Rules data is only written by seeders, so everything is fillable for them.
    protected $guarded = [];

    public function subclasses(): HasMany
    {
        return $this->hasMany(DndSubclass::class, 'class_id', 'class_id');
    }

    // Everything the class gains, level 1 to 20 (dnd_class_features).
    public function features(): HasMany
    {
        return $this->hasMany(DndClassFeature::class, 'class_id', 'class_id');
    }

    // Tools the class gives (dnd_tool_grants).
    public function toolGrants(): HasMany
    {
        return $this->hasMany(DndToolGrant::class, 'class_id', 'class_id')->orderBy('tool_grant_id');
    }

    // Armor, shields and weapons the class gives training with (dnd_equipment_grants).
    public function equipmentGrants(): HasMany
    {
        return $this->hasMany(DndEquipmentGrant::class, 'class_id', 'class_id')->orderBy('equipment_grant_id');
    }

    // The class's spell list (pivot table dnd_class_spells).
    public function spells(): BelongsToMany
    {
        return $this->belongsToMany(DndSpell::class, 'dnd_class_spells', 'class_id', 'spell_id');
    }
}
