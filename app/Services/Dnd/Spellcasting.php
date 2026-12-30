<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Character;
use App\Models\Rules\DndSpell;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// All the magic of a character: every class that casts, and the spell slots they share.
class Spellcasting
{
    /** @var Collection<int, ClassCasting> */
    public readonly Collection $classes;

    public function __construct(private readonly Character $character)
    {
        $character->load(['dndClass', 'subclass', 'multiclasses.dndClass', 'multiclasses.subclass', 'spells.spell:spell_id,level,school']);

        $this->classes = $character->classLevels()
            ->map(fn (array $entry) => ClassCasting::make($character, $entry['class'], $entry['subclass'], $entry['level']))
            ->filter()->values();
    }

    /** @return array<int, int> slot level => number of slots, without Pact Magic */
    private function slots(): array
    {
        $casters = $this->classes->where('type', '!=', 'pact');

        // One caster uses its own table; the multiclass table is only for two or more.
        return SpellTables::slots($casters->count() === 1
            ? $casters->first()->casterLevel()
            : $casters->sum(fn (ClassCasting $c) => $c->sharedCasterLevel()));
    }

    /** @return array{level: int, total: int}|null */
    private function pactSlots(): ?array
    {
        $warlock = $this->classes->firstWhere('type', 'pact');

        return $warlock ? SpellTables::pact($warlock->level) : null;
    }

    // $key: a slot level, or 'pact'. Never more than there are: a lower level can take slots away.
    private function used(int|string $key, int $total): int
    {
        return min($total, $this->character->spent_spell_slots[$key] ?? 0);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $pact = $this->pactSlots();

        return [
            // Cantrips grow with the whole character, not with the class.
            'character_level' => $this->character->level,
            'classes' => $this->classes->map->toArray(),
            'slots' => collect($this->slots())
                ->map(fn (int $total, int $level) => ['level' => $level, 'total' => $total, 'used' => $this->used($level, $total)])->values(),
            // Kept apart: these come back on a short rest.
            'pact_slots' => $pact ? [...$pact, 'used' => $this->used('pact', $pact['total'])] : null,
        ];
    }

    /** @return Collection<int, DndSpell> everything the page can show */
    public function spells(): Collection
    {
        return DndSpell::with(['classes:class_id,class_name', 'grants.subclass.dndClass:class_id,class_name'])
            ->whereIn('spell_id', $this->classes->flatMap->mentionedIds()->unique())
            ->orderBy('level')->orderBy('spell_name')->get();
    }

    /**
     * Learns or prepares a spell. In a spellbook $prepared says which of the two; everywhere else a
     * picked spell is always ready.
     *
     * @throws ValidationException when the class can't have the spell, or no more of them
     */
    public static function pick(Character $character, DndSpell $spell, int $classId, bool $prepared): void
    {
        DB::transaction(function () use ($character, $spell, $classId, $prepared): void {
            // Locked, so two quick clicks can't both take the last free place.
            Character::lockForUpdate()->findOrFail($character->id);

            $casting = (new self($character))->class($classId);
            // A spell already picked stays allowed after losing a level, so it can still be unprepared.
            $known = $character->spells->where('class_id', $classId)->contains('spell_id', $spell->spell_id);
            if (! $known && ! $casting->optionIds()->contains($spell->spell_id)) {
                throw ValidationException::withMessages([
                    'spell' => "{$spell->spell_name} isn't available to a level {$casting->level} {$casting->class->class_name}.",
                ]);
            }

            $pick = $character->spells()->updateOrCreate(
                ['class_id' => $classId, 'spell_id' => $spell->spell_id],
                ['is_prepared' => $prepared || $casting->mode !== 'spellbook' || $spell->level === 0],
            );

            // Saved first and then counted: the same count the page shows. Too many = rolled back.
            // Unpreparing never makes it worse, so that is always allowed.
            $limit = $known && ! $pick->is_prepared ? null : (new self($character))->class($classId)->brokenLimit($pick);
            if ($limit) {
                throw ValidationException::withMessages(['spell' => $limit]);
            }
        });
    }

    /**
     * Sets how many slots of one level are used. The number itself and not "one more", so a request
     * that is sent twice does no harm.
     *
     * @throws ValidationException when the character has fewer slots than that
     */
    public static function spend(Character $character, int $level, bool $pact, int $used): void
    {
        DB::transaction(function () use ($character, $level, $pact, $used): void {
            // Locked and read again: all levels share one column, so two changes at the same moment
            // would otherwise undo each other.
            $fresh = Character::lockForUpdate()->findOrFail($character->id);
            $casting = new self($fresh);
            $pactSlots = $casting->pactSlots();
            $total = $pact
                ? ($pactSlots && $pactSlots['level'] === $level ? $pactSlots['total'] : 0)
                : ($casting->slots()[$level] ?? 0);

            if ($used > $total) {
                throw ValidationException::withMessages(['used' => "This character has {$total} spell slots of level {$level}."]);
            }

            $spent = $fresh->spent_spell_slots ?? [];
            $spent[$pact ? 'pact' : $level] = $used;
            // Not fillable: only set here, after checking the number.
            $fresh->spent_spell_slots = array_filter($spent) ?: null;
            $fresh->save();
        });
    }

    /** @throws ValidationException when the character doesn't cast with this class */
    public function class(int $classId): ClassCasting
    {
        return $this->classes->first(fn (ClassCasting $c) => $c->class->class_id === $classId)
            ?? throw ValidationException::withMessages(['class_id' => 'This character has no spells from that class.']);
    }
}
