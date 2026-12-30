<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Character;
use App\Models\CharacterSpell;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndSpell;
use App\Models\Rules\DndSpellGrant;
use App\Models\Rules\DndSubclass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The spellcasting of ONE class of a character. Each class counts on its own, as the multiclass
 * rules say: a Paladin 3 / Wizard 2 prepares like a level 3 Paladin and like a level 2 Wizard.
 * Only the spell slots are shared (see Spellcasting).
 */
class ClassCasting
{
    public readonly string $type;

    public readonly string $ability;

    // known:     picks stay until the next level (2014 Bard, Ranger, Sorcerer, Warlock...).
    // prepared:  picks any spell of the class list again after a long rest.
    // spellbook: the Wizard. Prepares too, but only from the spells written in the book.
    public readonly string $mode;

    /** @var Collection<int, DndSpellGrant>|null */
    private ?Collection $grants = null;

    private function __construct(
        private readonly Character $character,
        public readonly DndClass $class,
        public readonly ?DndSubclass $subclass,
        public readonly int $level,
        DndClass|DndSubclass $caster,
    ) {
        $this->type = $caster->caster_type;
        $this->ability = $caster->spellcasting_ability;
        $this->mode = $class->slug === 'wizard' ? 'spellbook' : ($caster->spell_preparation ?? 'prepared');
    }

    // null when this class doesn't cast. A Fighter or Rogue only does through its subclass.
    public static function make(Character $character, ?DndClass $class, ?DndSubclass $subclass, int $level): ?self
    {
        $caster = $class?->caster_type !== 'none' ? $class : $subclass;
        if (! $caster?->caster_type || $caster->caster_type === 'none' || ! $caster->spellcasting_ability) {
            return null;
        }

        return new self($character, $class, $subclass, $level, $caster);
    }

    // ---- Numbers ------------------------------------------------------------------------------

    // The class level at which spellcasting starts.
    public function startsAt(): int
    {
        return match (true) {
            $this->type === 'third' => 3,
            $this->type === 'half' && $this->class->ruleset === '2014' => 2,
            default => 1,
        };
    }

    // What this class adds up to on the slot table when it's the only one: half casters round up.
    public function casterLevel(): int
    {
        if ($this->type === 'pact' || $this->level < $this->startsAt()) {
            return 0;
        }

        return (int) ceil($this->level / $this->divisor());
    }

    // The same for a multiclass character, where 2014 rounds down (the Artificer never does).
    public function sharedCasterLevel(): int
    {
        $roundsUp = $this->type === 'artificer' || ($this->type === 'half' && $this->class->ruleset === '2024');

        return match (true) {
            $this->type === 'pact' => 0,
            $roundsUp => $this->casterLevel(),
            default => intdiv($this->level, $this->divisor()),
        };
    }

    private function divisor(): int
    {
        return ['full' => 1, 'half' => 2, 'artificer' => 2, 'third' => 3][$this->type];
    }

    // The highest spell level it can learn or prepare. By its own level, also when the shared
    // slots go higher.
    public function maxSpellLevel(): int
    {
        return $this->type === 'pact'
            ? SpellTables::pact($this->level)['level']
            : count(SpellTables::slots($this->casterLevel()));
    }

    // Mystic Arcanum: a Warlock gets one spell each of 6th to 9th level, outside the slots.
    /** @return list<int> */
    private function arcanumLevels(): array
    {
        $unlocks = [6 => 11, 7 => 13, 8 => 15, 9 => 17];

        return $this->type === 'pact' ? array_keys(array_filter($unlocks, fn (int $level) => $this->level >= $level)) : [];
    }

    public function modifier(): int
    {
        $column = ['str' => 'strength', 'dex' => 'dexterity', 'con' => 'constitution', 'int' => 'intelligence', 'wis' => 'wisdom', 'cha' => 'charisma'][$this->ability];

        // floor, not intdiv: a score of 9 is -1, and intdiv would round that to 0.
        return (int) floor(($this->character->{$column} - 10) / 2);
    }

    // Magic items that give a bonus aren't counted here yet. The character sheet does count them (web app, lib/itemBonuses.ts).
    public function attackBonus(): int
    {
        return $this->character->proficiencyBonus() + $this->modifier();
    }

    public function saveDc(): int
    {
        return 8 + $this->attackBonus();
    }

    // How many leveled spells it knows or has prepared. null = no number in the books.
    private function maxSpells(): ?int
    {
        if ($this->level < $this->startsAt()) {
            return 0;
        }

        $count = SpellTables::spells($this->class->ruleset, $this->class->slug, $this->type, $this->level);
        // 2014 prepared casters: ability modifier + level (half the level for half casters), at least 1.
        if ($count === null && $this->class->ruleset === '2014' && $this->mode !== 'known') {
            $count = max(1, $this->modifier() + intdiv($this->level, $this->divisor()));
        }

        // College of Lore's extra secrets come on top.
        return $count === null ? null : $count + ($this->hasLoreSecrets() ? 2 : 0);
    }

    // ---- Which spells -------------------------------------------------------------------------

    /** @return Collection<int, DndSpellGrant> what the class and subclass give at this level */
    private function grants(): Collection
    {
        $variant = $this->variant();

        return $this->grants ??= $this->allGrants()->with('spell:spell_id,level')
            ->where('class_level', '<=', $this->level)
            // Lists to choose between only count once the player chose.
            ->where(fn (Builder $q) => $q->whereNull('variant')->when($variant, fn (Builder $q) => $q->orWhere('variant', $variant)))
            ->orderBy('class_level')->orderBy('spell_grant_id')->get();
    }

    private function allGrants(): Builder
    {
        return DndSpellGrant::query()->where(fn (Builder $q) => $q
            ->where('class_id', $this->class->class_id)
            ->when($this->subclass, fn (Builder $q) => $q->orWhere('subclass_id', $this->subclass->subclass_id)));
    }

    // "arctic" for a Circle of the Land druid; null when not chosen or nothing to choose.
    private function variant(): ?string
    {
        return $this->character->spell_variants[$this->subclass?->slug] ?? null;
    }

    /** @return Collection<int, string> */
    public function variants(): Collection
    {
        return $this->allGrants()->whereNotNull('variant')->distinct()->orderBy('variant')->pluck('variant');
    }

    // Always ready, and never counted.
    private function gained(): Collection
    {
        return $this->grants()->where('kind', 'prepared')->unique('spell_id')->values();
    }

    // What the player picked. A spell the class gives by now isn't a pick anymore.
    /** @return Collection<int, CharacterSpell> */
    private function picks(): Collection
    {
        return $this->character->spells->where('class_id', $this->class->class_id)
            ->whereNotIn('spell_id', $this->gained()->pluck('spell_id'))->values();
    }

    // The classes whose list it may choose from freely.
    /** @return list<string> */
    private function lists(): array
    {
        $book2024 = $this->class->ruleset === '2024';

        return match (true) {
            $this->type === 'third' => ['wizard'],
            $this->subclass?->slug === 'divine-soul' => ['sorcerer', 'cleric'],
            // 2024 Magical Secrets opens these lists for good.
            $this->class->slug === 'bard' && $book2024 && $this->level >= 10 => ['bard', 'cleric', 'druid', 'wizard'],
            default => [$this->class->slug],
        };
    }

    // Bard spells from other lists, a limited number: 2014 Magical Secrets, and College of Lore.
    private function secrets(): int
    {
        $own = $this->class->slug === 'bard' && $this->class->ruleset === '2014'
            ? 2 * count(array_filter([10, 14, 18], fn (int $level) => $this->level >= $level))
            : 0;

        return $own + ($this->hasLoreSecrets() ? 2 : 0);
    }

    private function hasLoreSecrets(): bool
    {
        return $this->class->slug === 'bard' && $this->level >= 6 && in_array($this->subclass?->slug, ['lore', 'college-of-lore'], true);
    }

    // 2014 Eldritch Knights and Arcane Tricksters keep to two schools, with a few exceptions.
    /** @return list<string> */
    private function schools(): array
    {
        return $this->class->ruleset !== '2014' ? [] : match ($this->subclass?->slug) {
            'eldritch-knight' => ['Abjuration', 'Evocation'],
            'arcane-trickster' => ['Enchantment', 'Illusion'],
            default => [],
        };
    }

    /** @return Collection<int, int> ids of the spells on its own lists, whatever their level */
    private function ownListIds(): Collection
    {
        return $this->ownListIds ??= DndSpell::where('ruleset', $this->class->ruleset)
            ->where(fn (Builder $q) => $q
                ->whereHas('classes', fn (Builder $c) => $c->whereIn('dnd_classes.slug', $this->lists()))
                ->orWhereIn('spell_id', $this->grants()->where('kind', 'expanded')->pluck('spell_id')))
            ->pluck('spell_id');
    }

    private ?Collection $ownListIds = null;

    /** @return Collection<int, int> ids of every spell it could pick at this level */
    public function optionIds(): Collection
    {
        $levels = [...($this->maxSpellLevel() ? range(1, $this->maxSpellLevel()) : []), ...$this->arcanumLevels()];
        $secrets = $this->secrets() > 0;

        return DndSpell::where('ruleset', $this->class->ruleset)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $own) => $own->whereIn('spell_id', $this->ownListIds())
                    ->whereIn('level', $this->maxCantrips() ? [0, ...$levels] : $levels))
                ->when($secrets, fn (Builder $q) => $q->orWhere(fn (Builder $any) => $any->whereIn('level', $levels)
                    ->when($this->class->ruleset === '2024', fn (Builder $q) => $q
                        ->whereHas('classes', fn (Builder $c) => $c->whereIn('dnd_classes.slug', ['cleric', 'druid', 'wizard']))))))
            ->whereNotIn('spell_id', $this->gained()->pluck('spell_id'))
            ->pluck('spell_id');
    }

    private function maxCantrips(): int
    {
        return $this->level < $this->startsAt() ? 0 : SpellTables::cantrips($this->class->slug, $this->type, $this->level);
    }

    /**
     * Every limit with how much of it is used. The page shows them, and Spellcasting::pick() checks
     * them: a pick is refused when it goes over one of the limits it counts for.
     *
     * @return list<array{key: string, label: string, max: ?int, counts: \Closure(CharacterSpell): bool}>
     */
    private function rules(): array
    {
        $arcana = $this->arcanumLevels();
        $leveled = fn (CharacterSpell $s) => $s->spell->level > 0 && ! in_array($s->spell->level, $arcana, true);
        $rules = [];

        if ($this->maxCantrips()) {
            $rules[] = ['key' => 'cantrips', 'label' => 'Cantrips known', 'max' => $this->maxCantrips(), 'counts' => fn ($s) => $s->spell->level === 0];
        }
        $rules[] = [
            'key' => 'spells', 'label' => $this->mode === 'known' ? 'Spells known' : 'Spells prepared', 'max' => $this->maxSpells(),
            'counts' => fn ($s) => $leveled($s) && $s->is_prepared,
        ];
        if ($this->mode === 'spellbook') {
            // No limit: a wizard can always copy more. The number is what the levels alone give.
            $rules[] = ['key' => 'spellbook', 'label' => 'In spellbook ('.(4 + 2 * $this->level).' from levels)', 'max' => null, 'counts' => $leveled];
        }
        foreach ($arcana as $level) {
            $rules[] = ['key' => "arcanum-{$level}", 'label' => "Mystic Arcanum, level {$level}", 'max' => 1, 'counts' => fn ($s) => $s->spell->level === $level];
        }
        if ($this->secrets()) {
            $rules[] = ['key' => 'secrets', 'label' => 'Magical Secrets', 'max' => $this->secrets(), 'counts' => fn ($s) => $leveled($s) && ! $this->ownListIds()->contains($s->spell_id)];
        }
        if ($schools = $this->schools()) {
            $any = count(array_filter([3, 8, 14, 20], fn (int $level) => $this->level >= $level));
            $rules[] = ['key' => 'any-school', 'label' => 'Not '.implode(' or ', $schools), 'max' => $any, 'counts' => fn ($s) => $leveled($s) && ! in_array($s->spell->school, $schools, true)];
        }

        return $rules;
    }

    // The label of the limit this pick goes over, or null when it fits.
    public function brokenLimit(CharacterSpell $pick): ?string
    {
        foreach ($this->rules() as $rule) {
            if ($rule['max'] !== null && $rule['counts']($pick) && $this->picks()->filter($rule['counts'])->count() > $rule['max']) {
                return "{$rule['label']}: {$rule['max']} is the most at this level.";
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $variants = $this->variants();

        return [
            'class' => ['id' => $this->class->class_id, 'slug' => $this->class->slug, 'name' => $this->class->class_name],
            'subclass' => $this->subclass ? ['id' => $this->subclass->subclass_id, 'name' => $this->subclass->subclass_name] : null,
            'level' => $this->level,
            'starts_at' => $this->startsAt(),
            'mode' => $this->mode,
            'caster_type' => $this->type,
            'ability' => $this->ability,
            'ability_modifier' => $this->modifier(),
            'proficiency_bonus' => $this->character->proficiencyBonus(),
            'save_dc' => $this->saveDc(),
            'attack_bonus' => $this->attackBonus(),
            'max_spell_level' => $this->maxSpellLevel(),
            'limits' => array_map(fn (array $rule) => [
                'key' => $rule['key'], 'label' => $rule['label'], 'max' => $rule['max'],
                'used' => $this->picks()->filter($rule['counts'])->count(),
            ], $this->rules()),
            'variants' => $variants->isEmpty() ? null : ['chosen' => $this->variant(), 'options' => $variants],
            'picks' => $this->picks()->map(fn (CharacterSpell $s) => ['spell_id' => $s->spell_id, 'is_prepared' => $s->is_prepared]),
            'gained' => $this->gained()->map(fn (DndSpellGrant $g) => ['spell_id' => $g->spell_id, 'class_level' => $g->class_level]),
            // On the list because of the subclass, but still to be picked (2014 Warlock patrons).
            'expanded' => $this->grants()->where('kind', 'expanded')->pluck('spell_id')->unique()->values(),
            'options' => $this->optionIds(),
        ];
    }

    /** @return Collection<int, int> every spell toArray() mentions */
    public function mentionedIds(): Collection
    {
        return $this->optionIds()->concat($this->picks()->pluck('spell_id'))->concat($this->grants()->pluck('spell_id'))->unique();
    }
}
