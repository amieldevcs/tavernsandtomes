<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Database\Factories\Rules\DndSubclassFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A subclass (Champion, Eldritch Knight...). Always belongs to one class; its ruleset is the class's.
#[UseFactory(DndSubclassFactory::class)]
class DndSubclass extends Model
{
    use HasFactory;

    protected $table = 'dnd_subclasses';
    protected $primaryKey = 'subclass_id';
    protected $guarded = [];

    public function dndClass(): BelongsTo
    {
        return $this->belongsTo(DndClass::class, 'class_id', 'class_id');
    }

    // Everything the subclass gives, by class level (dnd_subclass_features).
    public function features(): HasMany
    {
        return $this->hasMany(DndSubclassFeature::class, 'subclass_id', 'subclass_id');
    }

    // Armor, shields and weapons the subclass gives training with (dnd_equipment_grants).
    public function equipmentGrants(): HasMany
    {
        return $this->hasMany(DndEquipmentGrant::class, 'subclass_id', 'subclass_id')->orderBy('equipment_grant_id');
    }
}
