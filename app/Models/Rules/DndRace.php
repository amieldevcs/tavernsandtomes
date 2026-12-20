<?php

namespace App\Models\Rules;

use Database\Factories\Rules\DndRaceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    // Races a player may pick: DndRace::selectable()->... Excludes group rows like plain "Dwarf".
    public function scopeSelectable(Builder $query): void
    {
        $query->where('is_selectable', true);
    }
}
