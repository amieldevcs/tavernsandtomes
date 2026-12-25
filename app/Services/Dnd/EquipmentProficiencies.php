<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Enums\WeaponGroup;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndEquipmentGrant;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Which armor, shields and weapons one character is trained with, and where that comes from.
 *
 * Its own class and not more methods on Character, because it answers two questions from the same
 * list: "what is this character proficient with?" (the sheet) and "with THIS item?" (their gear).
 */
class EquipmentProficiencies
{
    // In the order the sheet shows them.
    private const ARMOR = [
        'light-armor' => 'Light armor',
        'medium-armor' => 'Medium armor',
        'heavy-armor' => 'Heavy armor',
        'shield' => 'Shields',
    ];

    /** @var Collection<int, array{source: string, grant: DndEquipmentGrant}> */
    private Collection $entries;

    public function __construct(private readonly Character $character)
    {
        // A subrace also has what its parent race gives: a Hill Dwarf has the Dwarf's weapons.
        $race = collect([$character->race?->parent, $character->race])->filter()
            ->flatMap(fn (DndRace $r) => $this->from($r->race_name, $r->equipmentGrants));

        // Position 0 is the starting class; an extra class gives less.
        $classes = $character->classLevels()->values()->flatMap(function (array $entry, int $i): Collection {
            /** @var DndClass|null $class */
            $class = $entry['class'];
            if ($class === null) {
                return collect();
            }
            $own = $this->from($class->class_name, $class->equipmentGrants
                ->whereIn('applies_to', ['always', $i === 0 ? 'starting' : 'multiclass']));

            // The subclass can already be picked before the class is high enough to have it.
            $subclass = $entry['level'] >= $class->subclass_level ? $entry['subclass'] : null;

            return $subclass
                ? $own->concat($this->from($subclass->subclass_name, $subclass->equipmentGrants))
                : $own;
        });

        $this->entries = $race->concat($classes)->values();
    }

    /**
     * Light armor, medium armor, heavy armor and shields: only the ones the character has.
     *
     * @return list<array{key: string, name: string, sources: list<string>}>
     */
    public function armor(): array
    {
        $sources = $this->sourcesOf('armor');

        return collect(self::ARMOR)
            ->filter(fn (string $name, string $key) => $sources->has($key))
            ->map(fn (string $name, string $key) => ['key' => $key, 'name' => $name, 'sources' => $sources[$key]])
            ->values()->all();
    }

    /**
     * The groups first ("Simple weapons"), then the weapons that are named one by one.
     *
     * @return list<array{key: string, name: string, sources: list<string>}>
     */
    public function weapons(): array
    {
        $sources = $this->sourcesOf('weapons');
        [$groups, $slugs] = $sources->keys()->partition(fn (string $key) => WeaponGroup::tryFrom($key) !== null);

        $names = $slugs->isEmpty() ? collect() : DndItem::where('ruleset', $this->character->race?->ruleset)
            ->whereIn('slug', $slugs)->pluck('item_name', 'slug');

        return $groups->sortBy(fn (string $key) => array_search(WeaponGroup::from($key), WeaponGroup::cases(), true))
            ->map(fn (string $key) => ['key' => $key, 'name' => WeaponGroup::from($key)->label(), 'sources' => $sources[$key]])
            // Until the catalog is synced a weapon is shown by its slug: leaving it out would say
            // the character isn't proficient.
            ->concat($slugs->map(fn (string $slug) => [
                'key' => $slug, 'name' => $names[$slug] ?? Str::headline($slug), 'sources' => $sources[$slug],
            ])->sortBy('name'))
            ->values()->all();
    }

    // Null = proficiency doesn't apply (rope, a potion). D&D doesn't forbid using an item without
    // proficiency, it makes it worse, so callers should warn and not refuse.
    public function covers(DndItem $item): ?bool
    {
        if ($item->kind === ItemKind::Armor) {
            // "armor" is a magic type that fits several sorts, so there's nothing to compare yet.
            return $item->category === ItemCategory::Armor
                ? null
                : $this->sourcesOf('armor')->has($item->category->value);
        }
        if ($item->kind !== ItemKind::Weapon || $item->is_magic_type) {
            return null;
        }

        return $this->sourcesOf('weapons')->keys()
            ->contains(fn (string $key) => $key === $item->slug || WeaponGroup::tryFrom($key)?->includes($item));
    }

    /** @return Collection<int, array{source: string, grant: DndEquipmentGrant}> */
    private function from(string $source, iterable $grants): Collection
    {
        return collect($grants)->map(fn (DndEquipmentGrant $grant) => ['source' => $source, 'grant' => $grant])->values();
    }

    // key => everything that gives it: ["simple" => ["Bard", "Rogue"]].
    /** @return Collection<string, list<string>> */
    private function sourcesOf(string $column): Collection
    {
        $sources = [];
        foreach ($this->entries as ['source' => $source, 'grant' => $grant]) {
            foreach ($grant->{$column} as $key) {
                $sources[$key][] = $source;
            }
        }

        return collect($sources)->map(fn (array $names) => array_values(array_unique($names)));
    }
}
