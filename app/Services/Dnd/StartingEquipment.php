<?php

namespace App\Services\Dnd;

use App\Enums\StartingItemGroup;
use App\Models\Character;
use App\Models\Rules\DndEquipmentPack;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndStartingEquipment;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The items a character may start with, from their STARTING class (an extra class gives none).
 *
 * The character may be an unsaved one: while creating, only race, class and subclass are known.
 */
class StartingEquipment
{
    private readonly EquipmentProficiencies $proficiencies;

    /** @var Collection<string, DndItem> normal items by slug */
    private readonly Collection $catalog;

    /** @var Collection<string, DndEquipmentPack> */
    private readonly Collection $packs;

    /** @var Collection<int, DndStartingEquipment> */
    private readonly Collection $rows;

    public function __construct(Character $character)
    {
        $this->proficiencies = new EquipmentProficiencies($character);
        $ruleset = $character->dndClass->ruleset;

        $this->rows = DndStartingEquipment::where('class_id', $character->class_id)
            ->orderBy('choice')->orderBy('option')->get();
        $this->packs = DndEquipmentPack::where('ruleset', $ruleset)->get()->keyBy('slug');
        // All normal items at once (about 250 rows): the "any martial weapon" lists need them anyway.
        $this->catalog = DndItem::where(['ruleset' => $ruleset, 'is_magical' => false])
            ->with('weaponStats', 'weaponProperties')->orderBy('item_name')->get()->keyBy('slug');
    }

    // The validation of a request that carries choices; StartingEquipment::resolve() does the rest.
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'starting_equipment' => ['nullable', 'array', 'max:20'],
            'starting_equipment.*.choice' => ['required', 'integer', 'distinct'],
            'starting_equipment.*.option' => ['required', 'string', 'size:1'],
            'starting_equipment.*.picks' => ['nullable', 'array', 'max:10'],
            'starting_equipment.*.picks.*' => ['required', 'integer'],
        ];
    }

    /**
     * Every choice with its options, ready for the web app.
     *
     * @return list<array{choice: int, options: list<array<string, mixed>>}>
     */
    public function choices(): array
    {
        return $this->rows->groupBy('choice')
            ->map(fn (Collection $options, int $choice) => [
                'choice' => $choice,
                'options' => $options->map(fn (DndStartingEquipment $row) => $this->describe($row))->values()->all(),
            ])->values()->all();
    }

    /**
     * Turns what the player chose into items and gold. Every choice must be answered.
     *
     * @param  list<array{choice: int|string, option: string, picks?: list<int|string>|null}>  $chosen
     * @return array{items: array<int, int>, gold: int}  item_id => quantity
     *
     * @throws ValidationException
     */
    public function resolve(array $chosen): array
    {
        $chosen = collect($chosen)->keyBy(fn (array $c) => (int) $c['choice']);
        $byChoice = $this->rows->groupBy('choice');
        if ($chosen->keys()->diff($byChoice->keys())->isNotEmpty()) {
            $this->fail('These starting items belong to another class.');
        }

        $items = [];
        $gold = 0;
        foreach ($byChoice as $choice => $options) {
            $answer = $chosen[$choice] ?? $this->fail('Choose an option for every starting item.');
            $row = $options->firstWhere('option', $answer['option']) ?? $this->fail('That starting item option does not exist.');
            $option = $this->describe($row);

            if (! $option['allowed']) {
                $this->fail('This character is not proficient with one of the chosen starting items.');
            }

            foreach ([...$option['items'], ...array_merge(...array_column($option['packs'], 'items'))] as $item) {
                if ($item['id'] === null) {
                    // Better no character than one that silently misses its armor.
                    $this->fail("The item catalog has no \"{$item['name']}\" yet. Run dnd:sync-rules.");
                }
                $items[$item['id']] = ($items[$item['id']] ?? 0) + $item['quantity'];
            }

            $picks = array_map(intval(...), array_values($answer['picks'] ?? []));
            if (count($picks) !== count($option['picks'])) {
                $this->fail('Pick an item for every open starting item.');
            }
            foreach ($option['picks'] as $i => $pick) {
                if (! in_array($picks[$i], array_column($pick['options'], 'id'), true)) {
                    $this->fail("One of the picks is not on the list \"{$pick['label']}\".");
                }
                $items[$picks[$i]] = ($items[$picks[$i]] ?? 0) + 1;
            }

            $gold += $row->gold;
        }

        return ['items' => $items, 'gold' => $gold];
    }

    /** @return array<string, mixed> */
    private function describe(DndStartingEquipment $row): array
    {
        $items = $packs = $picks = [];
        foreach ($row->items as $entry) {
            [$name, $quantity] = $this->parse($entry);

            if (str_starts_with($name, 'pick:')) {
                $group = StartingItemGroup::from(Str::after($name, 'pick:'));
                $options = $this->catalog->filter(fn (DndItem $item) => $group->includes($item))
                    ->map(fn (DndItem $item) => ['id' => $item->item_id, 'name' => $item->item_name])->values()->all();
                // "Two martial weapons" are two picks: they may differ.
                array_push($picks, ...array_fill(0, $quantity, ['label' => $group->label(), 'options' => $options]));
            } elseif ($pack = $this->packs->get($name)) {
                $packs[] = ['name' => $pack->pack_name, 'items' => array_map(fn (string $e) => $this->item(...$this->parse($e)), $pack->items)];
            } else {
                $items[] = $this->item($name, $quantity);
            }
        }

        return [
            'option' => $row->option,
            // False = "if proficient", and this character isn't.
            'allowed' => ! $row->if_proficient || collect($items)->every(
                fn (array $item) => $item['id'] === null || $this->proficiencies->covers($this->catalog[$item['slug']]) !== false),
            'gold' => $row->gold,
            'items' => $items,
            'packs' => $packs,
            'picks' => $picks,
        ];
    }

    /** @return array{id: ?int, slug: string, name: string, quantity: int} */
    private function item(string $slug, int $quantity): array
    {
        $item = $this->catalog->get($slug);

        // id null = the catalog isn't synced yet. The name still shows what it would be.
        return ['id' => $item?->item_id, 'slug' => $slug, 'name' => $item->item_name ?? Str::headline($slug), 'quantity' => $quantity];
    }

    // "arrow*20" -> ["arrow", 20]
    /** @return array{string, int} */
    private function parse(string $entry): array
    {
        [$name, $quantity] = [...explode('*', $entry, 2), 1];

        return [$name, (int) $quantity];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['starting_equipment' => $message]);
    }
}
