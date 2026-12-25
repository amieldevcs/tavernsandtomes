<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Enums\ItemBonusTarget;
use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Rules\DndItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use SplFileObject;

/**
 * Our own item data (database/data/rules/items.csv), put on top of what the API gives: names for
 * magic types, book corrections, missing descriptions and bonuses. ItemImporter applies it at the
 * end of every import, so importing again never undoes it.
 *
 * Same cell rules as the other rules CSVs: empty = keep what's there, NULL = clear it.
 * One difference: an empty `ruleset` means the row counts for both.
 *
 * `split_from` makes a new item out of a combined one: 2024 has a single "Ioun Stone" for all
 * fourteen, which can't have one bonus. Each stone gets its own row, and the combined item goes.
 */
class ItemCorrections
{
    // add: +value (never above `max`). set: becomes value. at_least: becomes value unless it's
    // already higher ("your Strength is 19, no effect if it's 19 or higher").
    private const BONUS_TYPES = ['add', 'set', 'at_least'];

    // Every one listed has to be true for the bonus to count.
    private const BONUS_CONDITIONS = ['no_armor', 'no_shield', 'good_alignment', 'evil_alignment', 'cleric_or_paladin'];

    // What a split item takes over from the combined one. The rest comes from its CSV row.
    private const SPLIT_COPIES = [
        'kind', 'category', 'is_magical', 'requires_attunement', 'attunement_by', 'image_url', 'cost_cp', 'weight', 'source',
    ];

    // A property (not a constant) so tests can point it at their own file.
    public string $path;

    public function __construct()
    {
        $this->path = database_path('data/rules/items.csv');
    }

    /**
     * Applies the rows for one ruleset. Returns a message for each row whose item doesn't exist
     * (usually a typo in the slug): worth telling, not worth stopping the import for.
     *
     * @return list<string>
     */
    public function apply(string $ruleset): array
    {
        $rows = $this->rows();

        // All or nothing: a combined item must not disappear while its parts aren't there yet.
        return DB::transaction(fn () => $this->applyRows($ruleset, $rows));
    }

    private function applyRows(string $ruleset, array $rows): array
    {
        $missing = [];
        $splitSlugs = [];
        foreach ($rows as $line => $row) {
            if (! in_array($row['ruleset'] ?? $ruleset, [$ruleset], true)) {
                continue;
            }

            $item = $this->find($ruleset, $row['slug']);
            if (isset($row['split_from'])) {
                $splitSlugs[] = $row['split_from'];
                $combined = $this->find($ruleset, $row['split_from']);
                if ($combined) {
                    $item ??= new DndItem(['ruleset' => $ruleset, 'slug' => $row['slug']]);
                    $item->fill($combined->only(self::SPLIT_COPIES));
                }
            }
            if (! $item) {
                $missing[] = "items.csv line {$line}: no {$ruleset} item \"{$row['slug']}\".";

                continue;
            }

            $values = array_diff_key($row, ['ruleset' => true, 'slug' => true, 'split_from' => true]);
            // One possible base: the item's own name is already right ("Dwarven Plate", not
            // "Dwarven Plate Armor"). 2014 and 2024 differ here, so the CSV can't know.
            if (isset($values['name_pattern']) && $item->baseItems()->count() < 2) {
                unset($values['name_pattern']);
            }
            $item->fill($values)->save();
        }

        // Every import brings the combined items back, so they are removed again every time.
        DndItem::where('ruleset', $ruleset)->whereIn('slug', array_unique($splitSlugs))->delete();

        return $missing;
    }

    private function find(string $ruleset, string $slug): ?DndItem
    {
        return DndItem::where('ruleset', $ruleset)->where('slug', $slug)->first();
    }

    // Every row, validated and with its empty cells left out, by its line number in the file.
    // All rows are checked before any is used, so a typo stops the import with a clear message.
    private function rows(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $csv = new SplFileObject($this->path);
        $csv->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $header = null;
        $rows = [];
        foreach ($csv as $index => $cells) {
            if ($header === null) {
                // Excel puts an invisible mark (BOM) before the first header.
                $cells[0] = preg_replace('/^\x{FEFF}/u', '', $cells[0]);
                $header = array_map(fn ($name) => strtolower(trim($name)), $cells);

                continue;
            }

            $line = $index + 1;
            if (count($cells) !== count($header)) {
                throw new RuntimeException("items.csv line {$line}: expected ".count($header).' columns, found '.count($cells).' (check for an unquoted comma).');
            }

            $row = [];
            foreach (array_combine($header, $cells) as $column => $value) {
                $value = trim($value);
                if ($value !== '') {
                    $row[$column] = strtoupper($value) === 'NULL' ? null : $value;
                }
            }
            $rows[$line] = $this->validate($row, $line);
        }

        return $rows;
    }

    private function validate(array $row, int $line): array
    {
        $validator = Validator::make($row, [
            'ruleset' => ['sometimes', Rule::in(RulesImporter::RULESETS)],
            'slug' => ['required', 'alpha_dash'],
            'split_from' => ['sometimes', 'alpha_dash', 'different:slug'],
            // A new item has nothing to fall back on for these.
            'item_name' => ['required_with:split_from', 'string', 'max:150'],
            'rarity' => ['required_with:split_from', Rule::in(ItemImporter::RARITIES)],
            'kind' => ['sometimes', Rule::enum(ItemKind::class)],
            'category' => ['sometimes', Rule::enum(ItemCategory::class)],
            // {item} is where the base item's name goes; without it the name would be wrong.
            'name_pattern' => ['sometimes', 'nullable', 'string', 'max:150', 'regex:/\{item\}/'],
            'description' => ['sometimes', 'nullable', 'string'],
            'bonuses' => ['sometimes', 'nullable', 'json'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        if ($validator->fails()) {
            throw new RuntimeException("items.csv line {$line}: ".implode(' ', $validator->errors()->all()));
        }

        // Only the known columns: a misspelled header can't reach the database.
        $values = $validator->validated();
        if (isset($values['bonuses'])) {
            // The model turns the array back into JSON when saving.
            $values['bonuses'] = $this->validBonuses(json_decode($values['bonuses'], true), $line);
        }

        return $values;
    }

    // The character sheet will calculate with these, so a typo ("saves") has to stop here: later
    // it would only show up as a bonus that quietly does nothing.
    private function validBonuses(mixed $bonuses, int $line): array
    {
        $validator = Validator::make(['bonuses' => $bonuses], [
            'bonuses' => ['required', 'list'],
            'bonuses.*' => ['array:target,type,value,max,when,weapons'],
            'bonuses.*.target' => ['required', Rule::in(ItemBonusTarget::allowed())],
            'bonuses.*.type' => ['required', Rule::in(self::BONUS_TYPES)],
            'bonuses.*.value' => ['required', 'integer'],
            'bonuses.*.max' => ['sometimes', 'integer'],
            'bonuses.*.when' => ['sometimes', 'list'],
            'bonuses.*.when.*' => [Rule::in(self::BONUS_CONDITIONS)],
            // Slugs of the weapons it counts for (Bracers of Archery).
            'bonuses.*.weapons' => ['sometimes', 'list'],
            'bonuses.*.weapons.*' => ['alpha_dash'],
        ]);
        if ($validator->fails()) {
            throw new RuntimeException("items.csv line {$line}: ".implode(' ', $validator->errors()->all()));
        }

        return $bonuses;
    }
}
