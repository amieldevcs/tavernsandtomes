<?php

namespace App\Models;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndClassFeature;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndRaceFeature;
use App\Models\Rules\DndSubclass;
use App\Models\Rules\DndSubclassFeature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

// A player's hero in one campaign. Created through the step form in the web app
// (character, skills; starting items and abilities come later).
class Character extends Model
{
    // user_id, campaign_id and the two image paths are NOT fillable: the controller sets them from the logged-in
    // user and the URL, so a request body can never create a character for someone else.
    protected $fillable = [
        'character_name',
        'race_id',
        'alignment',
        'languages',
        'level',
        'character_biography',
        'class_id',
        'subclass_id',
        'strength',
        'dexterity',
        'constitution',
        'intelligence',
        'wisdom',
        'charisma',
        'saving_throw_proficiencies',
        'skill_proficiencies',
        'skill_expertise',
        'saving_throw_expertise',
    ];

    // Defaults for the JSON lists, so a character made without them (e.g. in a test or
    // seeder) stores [] instead of failing the NOT NULL column.
    protected $attributes = [
        'saving_throw_proficiencies' => '[]',
        'skill_proficiencies' => '[]',
        'skill_expertise' => '[]',
        'saving_throw_expertise' => '[]',
    ];

    protected function casts(): array
    {
        return [
            // JSON column <-> PHP array, both ways.
            'languages' => 'array',
            'saving_throw_proficiencies' => 'array',
            'skill_proficiencies' => 'array',
            'skill_expertise' => 'array',
            'saving_throw_expertise' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Race, class and subclass come from the global rules tables (see the dnd_ migration).
    public function race(): BelongsTo
    {
        return $this->belongsTo(DndRace::class, 'race_id', 'race_id');
    }

    // Not called class(): "class" is a reserved word in PHP.
    public function dndClass(): BelongsTo
    {
        return $this->belongsTo(DndClass::class, 'class_id', 'class_id');
    }

    public function subclass(): BelongsTo
    {
        return $this->belongsTo(DndSubclass::class, 'subclass_id', 'subclass_id');
    }

    // Extra classes, in the order they were taken. Empty for a single-class character.
    public function multiclasses(): HasMany
    {
        return $this->hasMany(CharacterMulticlass::class, 'character_id')->orderBy('id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    // Diary entries. Private to the character's player (see CharacterPolicy::manageNotes).
    public function notes(): HasMany
    {
        return $this->hasMany(CharacterNote::class, 'character_id');
    }

    /**
     * 5e rule: +2 at levels 1-4, +3 at 5-8 ... +6 at 17-20. Always worked out from the level,
     * so it's right again the moment the level changes.
     */
    public function proficiencyBonus(): int
    {
        // "?? 1": a character that was only just created hasn't read the column default back.
        return 2 + intdiv(($this->level ?? 1) - 1, 4);
    }

    // ---- For the character sheet -------------------------------------------------------------
    // These read the race/class/subclass relations; CharacterController::show eager-loads them
    // so a sheet costs a fixed number of queries.

    /**
     * Racial traits: the parent race's first ("Dwarf"), then the subrace's own ("Dwarf (Hill)").
     * When both define the same trait (a Wood Elf's Speed), the subrace's version replaces it.
     *
     * @return Collection<int, DndRaceFeature>
     */
    public function raceTraits(): Collection
    {
        $own = $this->race?->features ?? collect();
        $inherited = $this->race?->parent?->features ?? collect();

        return collect($inherited)
            ->reject(fn (DndRaceFeature $trait) => $own->contains('feature_name', $trait->feature_name))
            ->concat($own)
            ->values();
    }

    /**
     * Every class with its own level, the starting class first.
     *
     * @return Collection<int, array{class: ?DndClass, subclass: ?DndSubclass, level: int}>
     */
    public function classLevels(): Collection
    {
        $extra = $this->multiclasses->map(fn (CharacterMulticlass $m) => [
            'class' => $m->dndClass, 'subclass' => $m->subclass, 'level' => $m->level,
        ]);

        // characters.level is the total, so the starting class has what the others leave.
        return collect([[
            'class' => $this->dndClass,
            'subclass' => $this->subclass,
            'level' => ($this->level ?? 1) - $extra->sum('level'),
        ]])->concat($extra);
    }

    /**
     * Class and subclass features gained so far, class by class, lowest level first. Each class
     * only counts its OWN level: a Paladin 3 / Wizard 2 has no level 5 features.
     *
     * @return Collection<int, array{class: string, feature: DndClassFeature|DndSubclassFeature}>
     */
    public function featuresGained(): Collection
    {
        return $this->classLevels()->flatMap(function (array $entry): Collection {
            $class = collect($entry['class']?->features)
                ->filter(fn (DndClassFeature $f) => $f->class_level <= $entry['level']);
            $subclass = collect($entry['subclass']?->features)
                ->filter(fn (DndSubclassFeature $f) => $f->subclass_level <= $entry['level']);

            // The two tables name the level column differently, hence the "??".
            return $class->concat($subclass)
                ->sortBy(fn ($f) => $f->class_level ?? $f->subclass_level)
                ->map(fn ($f) => ['class' => $entry['class']->class_name, 'feature' => $f])
                ->values();
        })->values();
    }

    /**
     * Maximum hit points by the standard 5e rule: the full hit die at level 1, then the die's
     * fixed average (d10 -> 6) for every later level, plus the constitution modifier each level.
     * A level always gives at least 1, however bad the constitution.
     *
     * Multiclassed: every class adds its own die for its own levels. Only the very first level of
     * the starting class gives the full die.
     * Null when a class has no hit die in the rules data.
     */
    public function maxHitPoints(): ?int
    {
        $classes = $this->classLevels();
        if ($classes->contains(fn (array $entry) => $entry['class']?->hit_die === null)) {
            return null;
        }

        // floor, not intdiv: a score of 9 is -1, and intdiv would round that to 0.
        $con = (int) floor((($this->constitution ?? 10) - 10) / 2);
        $average = fn (int $die) => max(1, intdiv($die, 2) + 1 + $con);

        // Count every level at the average, then swap the first one for the full die.
        $startingDie = $this->dndClass->hit_die;

        return $classes->sum(fn (array $entry) => $entry['level'] * $average($entry['class']->hit_die))
            - $average($startingDie) + max(1, $startingDie + $con);
    }

    /**
     * Hit points left. Never above the maximum, which can drop after the damage was recorded
     * (e.g. a lower constitution).
     */
    public function currentHitPoints(): ?int
    {
        $max = $this->maxHitPoints();

        return $max === null ? null : min($this->current_hit_points ?? $max, $max);
    }

    /**
     * Walking speed in feet, or null when the rules data doesn't say.
     *
     * The rules tables have no speed column; it's only written as text, either in a "Speed"
     * trait ("Your base walking speed is 25 feet.") or in the race's description ("Medium
     * humanoid, walking speed 25 ft."). So we take the first "<number> feet/ft" found, looking
     * at the most specific text first.
     */
    public function walkingSpeed(): ?int
    {
        $texts = [
            $this->raceTraits()->firstWhere('feature_name', 'Speed')?->description,
            $this->race?->description,
            $this->race?->parent?->description,
        ];

        foreach ($texts as $text) {
            if ($text !== null && preg_match('/(\d+)[\s-]*(?:feet|foot|ft)\b/i', $text, $match)) {
                return (int) $match[1];
            }
        }

        return null;
    }
}
