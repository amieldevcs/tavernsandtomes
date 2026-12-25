<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Database\Factories\Rules\DndRaceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// A race ("species" in 2024). Subraces like "Dwarf (Hill)" point at their parent race.
#[UseFactory(DndRaceFactory::class)]
class DndRace extends Model
{
    use HasFactory;

    protected $table = 'dnd_races';
    protected $primaryKey = 'race_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_selectable' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_race_id', 'race_id');
    }

    // The race's OWN traits (Darkvision, Fey Ancestry...). A subrace also gets its parent's:
    // see Character::raceTraits(), which joins the two.
    public function features(): HasMany
    {
        return $this->hasMany(DndRaceFeature::class, 'race_id', 'race_id');
    }

    // Tools the race gives (dnd_tool_grants). Like features(): only its OWN.
    public function toolGrants(): HasMany
    {
        return $this->hasMany(DndToolGrant::class, 'race_id', 'race_id')->orderBy('tool_grant_id');
    }

    // Armor, shields and weapons the race gives training with (dnd_equipment_grants).
    public function equipmentGrants(): HasMany
    {
        return $this->hasMany(DndEquipmentGrant::class, 'race_id', 'race_id')->orderBy('equipment_grant_id');
    }

    // Races a player may pick: DndRace::selectable()->... Excludes group rows like plain "Dwarf".
    public function scopeSelectable(Builder $query): void
    {
        $query->where('is_selectable', true);
    }
}
