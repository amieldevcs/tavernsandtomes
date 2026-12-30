<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndClassFeature;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndRaceFeature;
use App\Models\Rules\DndSubclass;
use App\Models\Rules\DndSubclassFeature;
use App\Models\Rules\DndToolGrant;
use App\Services\Dnd\StartingEquipment;
use App\Services\Inventory\Coins;
use App\Services\Inventory\Purse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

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
        'max_hit_points',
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

    // The coins money_cp is made of.
    /** @return array<string, int> */
    public function coins(): array
    {
        return $this->coins ?? Coins::split($this->money_cp);
    }

    protected function casts(): array
    {
        return [
            // JSON column <-> PHP array, both ways.
            'languages' => 'array',
            'coins' => 'array',
            'spell_variants' => 'array',
            'spent_spell_slots' => 'array',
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

    // Tools picked where the race or class gives a choice. Read them through toolProficiencies(),
    // which leaves out picks of a class or race the character no longer has.
    public function toolChoices(): HasMany
    {
        return $this->hasMany(CharacterToolChoice::class, 'character_id');
    }

    // Spells picked by the player. Read them through Spellcasting, which leaves out those of a class
    // the character no longer has and adds the ones the class gives.
    public function spells(): HasMany
    {
        return $this->hasMany(CharacterSpell::class, 'character_id');
    }

    // Everything they own.
    public function items(): HasMany
    {
        return $this->hasMany(OwnedItem::class, 'character_id')->orderBy('id');
    }

    /**
     * Gives the chosen starting items and gold. Call it inside a transaction.
     *
     * @param  list<array{choice: int|string, option: string, picks?: list<int|string>|null}>  $chosen
     *
     * @throws \Illuminate\Validation\ValidationException when a choice is missing or wrong
     */
    public function giveStartingEquipment(array $chosen): void
    {
        $given = (new StartingEquipment($this))->resolve($chosen);

        // The rules name shared items; the campaign may have its own version of one.
        $own = $this->campaign
            ? DndItem::withoutGlobalScope(DndItem::SHARED)->where('campaign_id', $this->campaign_id)
                ->whereIn('replaces_item_id', array_keys($given['items']))->pluck('item_id', 'replaces_item_id')
            : collect();
        foreach ($given['items'] as $itemId => $quantity) {
            $this->items()->create(['item_id' => $own[$itemId] ?? $itemId, 'quantity' => $quantity]);
        }
        if ($given['gold']) {
            (new Purse)->change($this, $given['gold'] * 100, ['description' => 'Starting gold']);
        }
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
     * Maximum hit points: the number the player entered, or the standard average until then.
     *
     * Never above the highest possible, which can drop below the entered number later (a lower
     * level or constitution). The stored number stays, so it's back once the limit allows it.
     * Null when a class has no hit die in the rules data.
     */
    public function maxHitPoints(): ?int
    {
        $highest = $this->highestHitPoints();
        if ($highest === null) {
            return null;
        }

        return min($this->max_hit_points ?? $this->standardHitPoints(), $highest);
    }

    /**
     * The most hit points these classes can give: every hit die at its highest roll, plus the
     * constitution modifier each level. Traits and feats that add hit points aren't counted.
     */
    public function highestHitPoints(): ?int
    {
        return $this->sumHitPoints(fn (int $die) => $die);
    }

    /**
     * The standard 5e rule for when nobody rolls: the full hit die at level 1, then the die's
     * fixed average (d10 -> 6) for every later level, plus the constitution modifier each level.
     */
    public function standardHitPoints(): ?int
    {
        $sum = $this->sumHitPoints(fn (int $die) => intdiv($die, 2) + 1);
        if ($sum === null) {
            return null;
        }

        // Every level was counted at the average; swap the starting class's first for the full die.
        $die = $this->dndClass->hit_die;

        return $sum - $this->hitPointsPerLevel(intdiv($die, 2) + 1) + $this->hitPointsPerLevel($die);
    }

    /**
     * Adds up every level of every class, each class with its own die. $roll says what a die
     * gives. Null when a class has no hit die in the rules data.
     *
     * @param  \Closure(int): int  $roll
     */
    private function sumHitPoints(\Closure $roll): ?int
    {
        $classes = $this->classLevels();
        if ($classes->contains(fn (array $entry) => $entry['class']?->hit_die === null)) {
            return null;
        }

        return $classes->sum(fn (array $entry) => $entry['level'] * $this->hitPointsPerLevel($roll($entry['class']->hit_die)));
    }

    // One level: the die plus the constitution modifier. Always at least 1, however bad that is.
    private function hitPointsPerLevel(int $roll): int
    {
        // floor, not intdiv: a score of 9 is -1, and intdiv would round that to 0.
        return max(1, $roll + (int) floor((($this->constitution ?? 10) - 10) / 2));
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
     * Where the character's tool proficiencies come from: race first, then class by class.
     *
     * "tools" is what they have: everything on a fixed grant, or the picks made so far when there
     * is something to choose. "options" is what a choice can be made from (empty when fixed).
     *
     * @return Collection<int, array{grant: DndToolGrant, source: string, tools: Collection, options: Collection}>
     */
    public function toolProficiencies(): Collection
    {
        $race = collect([$this->race?->parent, $this->race])->filter()
            ->flatMap(fn (DndRace $r) => $r->toolGrants->map(fn (DndToolGrant $g) => ['grant' => $g, 'source' => $r->race_name]));

        // Position 0 is the starting class; an extra class gives fewer tools.
        $classes = $this->classLevels()->pluck('class')->filter()->values()
            ->flatMap(fn (DndClass $class, int $i) => $class->toolGrants
                ->whereIn('applies_to', ['always', $i === 0 ? 'starting' : 'multiclass'])
                ->map(fn (DndToolGrant $g) => ['grant' => $g, 'source' => $class->class_name]));

        $entries = $race->concat($classes)->values();
        if ($entries->isEmpty()) {
            return $entries;
        }

        // One query for every tool on the page.
        $items = DndItem::where('ruleset', $this->race->ruleset)
            ->whereIn('slug', $entries->flatMap(fn (array $e) => $e['grant']->slugs())->unique())
            ->orderBy('item_name')
            ->get(['item_id', 'slug', 'item_name']);

        return $entries->map(function (array $entry) use ($items): array {
            $grant = $entry['grant'];
            $listed = $items->whereIn('slug', $grant->slugs())->values()
                ->map(fn (DndItem $item) => ['id' => $item->item_id, 'name' => $item->item_name]);

            if ($grant->choose > 0) {
                $picked = $this->toolChoices->where('tool_grant_id', $grant->tool_grant_id)->pluck('item_id');

                return [...$entry, 'tools' => $listed->whereIn('id', $picked)->values(), 'options' => $listed];
            }

            // The catalog is synced separately (dnd:sync-rules). Until then a fixed tool is shown
            // by its slug, because leaving it out would say the character doesn't have it.
            $unknown = collect($grant->slugs())->diff($items->pluck('slug'))
                ->map(fn (string $slug) => ['id' => null, 'name' => Str::headline($slug)]);

            return [...$entry, 'tools' => $listed->concat($unknown)->values(), 'options' => collect()];
        });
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
