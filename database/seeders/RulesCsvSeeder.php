<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\StartingItemGroup;
use App\Enums\ToolGroup;
use App\Enums\WeaponGroup;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SplFileObject;

/**
 * Loads hand-written rules data from CSV files in database/data/rules, ON TOP of the SRD.
 *
 * It runs after SrdSeeder, so every CSV row either:
 *  - ADDS a row that doesn't exist yet (e.g. the Eldritch Knight subclass), or
 *  - UPDATES a row that does (e.g. a description the SRD left out).
 * Rows are matched on their key columns (ruleset + slug, or parent + name for features),
 * never on ids, because ids are only known after seeding.
 *
 * Cell rules (so the files stay easy to fill in a spreadsheet):
 *  - Empty cell  = "leave as it is". On an UPDATE the database value is kept; on a new row the
 *                  column gets its default. That way a row can fix one column and leave the rest.
 *  - NULL        = really empty the value (e.g. NULL in spellcasting_ability).
 *  - Long text with commas or line breaks must be in double quotes (spreadsheets do this
 *    automatically when exporting CSV).
 *
 * Files (each is optional; header row first, column order doesn't matter):
 *  classes.csv           ruleset, slug, class_name, hit_die, subclass_level, caster_type,
 *                        spellcasting_ability, spell_preparation, description, source
 *  subclasses.csv        ruleset, class_slug, slug, subclass_name, caster_type,
 *                        spellcasting_ability, spell_preparation, description, source
 *  class_features.csv    ruleset, class_slug, feature_name, class_level, description
 *  subclass_features.csv ruleset, class_slug, subclass_slug, feature_name, subclass_level, description
 *  races.csv             ruleset, slug, race_name, parent_slug, is_selectable, description, source
 *                        (a parent must be on an earlier line, or come from the SRD)
 *  race_features.csv     ruleset, race_slug, feature_name, description
 *  backgrounds.csv       ruleset, slug, background_name, background_description, source
 *  tool_proficiencies.csv ruleset, slug, class_slug OR race_slug, applies_to, choose, tools
 *                        (tools: item slugs and/or groups with spaces between; choose 0 = all of them)
 *  equipment_proficiencies.csv ruleset, slug, class_slug (+ subclass_slug) OR race_slug, applies_to,
 *                        armor, weapons (item categories, and WeaponGroup names and/or item slugs)
 *  equipment_packs.csv   ruleset, slug, pack_name, items ("torch*10" = ten torches)
 *  starting_equipment.csv ruleset, class_slug, choice, option, if_proficient, gold, items
 *                        (item slugs, packs, or pick:<StartingItemGroup>)
 *
 * Every row is validated. A bad row stops the whole seed with "<file> line <n>: <problem>",
 * and nothing from that run is saved (one transaction), so a typo never half-loads the data.
 */
class RulesCsvSeeder extends Seeder
{
    // Same values the migration allows; validating here gives a readable message instead of a
    // raw Postgres CHECK-constraint error.
    private const RULESETS = ['2014', '2024'];
    private const CASTER_TYPES = ['full', 'half', 'artificer', 'third', 'pact', 'none'];
    private const ABILITIES = ['str', 'dex', 'con', 'int', 'wis', 'cha'];
    private const SPELL_PREPARATION = ['known', 'prepared'];

    // Folder with the CSV files. A property (not a constant) so tests can point it at fixtures.
    public string $path;

    public function __construct()
    {
        $this->path = database_path('data/rules');
    }

    public function run(): void
    {
        DB::transaction(function () {
            // Parents before children: a subclass row needs its class to exist already, which
            // may itself come from classes.csv.
            $this->import('classes.csv', fn (array $row) => $this->saveClass($row));
            $this->import('subclasses.csv', fn (array $row) => $this->saveSubclass($row));
            $this->import('class_features.csv', fn (array $row) => $this->saveClassFeature($row));
            $this->import('subclass_features.csv', fn (array $row) => $this->saveSubclassFeature($row));
            $this->import('races.csv', fn (array $row) => $this->saveRace($row));
            $this->import('race_features.csv', fn (array $row) => $this->saveRaceFeature($row));
            $this->import('backgrounds.csv', fn (array $row) => $this->saveBackground($row));
            $this->import('tool_proficiencies.csv', fn (array $row) => $this->saveToolGrant($row));
            $this->import('equipment_proficiencies.csv', fn (array $row) => $this->saveEquipmentGrant($row));
            $this->import('equipment_packs.csv', fn (array $row) => $this->saveEquipmentPack($row));
            $this->import('starting_equipment.csv', fn (array $row) => $this->saveStartingEquipment($row));
        });
    }

    // ---------------------------------------------------------------- one method per file

    private function saveClass(array $row): void
    {
        $key = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'slug' => ['required', 'alpha_dash', 'max:100'],
        ]);
        $isNew = ! DB::table('dnd_classes')->where($key)->exists();

        $data = $this->validate($row, [
            'class_name' => [$this->requiredIf($isNew), 'string', 'max:100'],
            'hit_die' => [$this->requiredIf($isNew), 'integer', Rule::in([6, 8, 10, 12])],
            'subclass_level' => ['sometimes', 'integer', 'between:1,20'],
            'caster_type' => ['sometimes', Rule::in(self::CASTER_TYPES)],
            'spellcasting_ability' => ['sometimes', 'nullable', Rule::in(self::ABILITIES)],
            'spell_preparation' => ['sometimes', 'nullable', Rule::in(self::SPELL_PREPARATION)],
            'description' => ['sometimes', 'nullable', 'string'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $this->save('dnd_classes', $key, $data);
    }

    private function saveSubclass(array $row): void
    {
        $classId = $this->classId($row);
        $key = ['class_id' => $classId] + $this->validate($row, ['slug' => ['required', 'alpha_dash', 'max:100']]);
        $isNew = ! DB::table('dnd_subclasses')->where($key)->exists();

        $data = $this->validate($row, [
            'subclass_name' => [$this->requiredIf($isNew), 'string', 'max:100'],
            // Subclass casting is optional (NULL = same as the class), so these are all nullable.
            'caster_type' => ['sometimes', 'nullable', Rule::in(self::CASTER_TYPES)],
            'spellcasting_ability' => ['sometimes', 'nullable', Rule::in(self::ABILITIES)],
            'spell_preparation' => ['sometimes', 'nullable', Rule::in(self::SPELL_PREPARATION)],
            'description' => ['sometimes', 'nullable', 'string'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $this->save('dnd_subclasses', $key, $data);
    }

    private function saveClassFeature(array $row): void
    {
        // Name + level identify a feature (Ability Score Improvement exists at several levels).
        $key = ['class_id' => $this->classId($row)] + $this->validate($row, [
            'feature_name' => ['required', 'string', 'max:150'],
            'class_level' => ['required', 'integer', 'between:1,20'],
        ]);
        $isNew = ! DB::table('dnd_class_features')->where($key)->exists();

        $data = $this->validate($row, [
            'description' => [$this->requiredIf($isNew), 'string'],
        ]);

        $this->save('dnd_class_features', $key, $data);
    }

    private function saveSubclassFeature(array $row): void
    {
        $classId = $this->classId($row);
        $subclassId = $this->subclassId($row, $classId);

        $key = ['subclass_id' => $subclassId] + $this->validate($row, [
            'feature_name' => ['required', 'string', 'max:150'],
            'subclass_level' => ['required', 'integer', 'between:1,20'],
        ]);
        $isNew = ! DB::table('dnd_subclass_features')->where($key)->exists();

        $data = $this->validate($row, [
            'description' => [$this->requiredIf($isNew), 'string'],
        ]);

        $this->save('dnd_subclass_features', $key, $data);
    }

    private function saveRace(array $row): void
    {
        $key = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'slug' => ['required', 'alpha_dash', 'max:100'],
        ]);
        $isNew = ! DB::table('dnd_races')->where($key)->exists();

        $data = $this->validate($row, [
            'race_name' => [$this->requiredIf($isNew), 'string', 'max:100'],
            // Slug of the parent race in the same ruleset ("dwarf" for "Dwarf (Hill)").
            // NULL turns a subrace back into a standalone race.
            'parent_slug' => ['sometimes', 'nullable', 'alpha_dash', Rule::notIn([$key['slug']])],
            // 1/0 (or true/false): can players pick it in character creation?
            'is_selectable' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        // The CSV names the parent by slug; the table stores its id.
        if (array_key_exists('parent_slug', $data)) {
            $parentSlug = $data['parent_slug'];
            unset($data['parent_slug']);
            $data['parent_race_id'] = $parentSlug === null ? null : (
                DB::table('dnd_races')->where(['ruleset' => $key['ruleset'], 'slug' => $parentSlug])->value('race_id')
                ?? $this->fail("unknown parent race \"{$parentSlug}\" (put the parent's row above this one)")
            );
        }
        if (array_key_exists('is_selectable', $data)) {
            // "0"/"1" from the CSV -> a real boolean for the boolean column.
            $data['is_selectable'] = filter_var($data['is_selectable'], FILTER_VALIDATE_BOOLEAN);
        }

        $this->save('dnd_races', $key, $data);
    }

    private function saveRaceFeature(array $row): void
    {
        $key = ['race_id' => $this->raceId($row)] + $this->validate($row, [
            'feature_name' => ['required', 'string', 'max:150'],
        ]);
        $isNew = ! DB::table('dnd_race_features')->where($key)->exists();

        $data = $this->validate($row, [
            'description' => [$this->requiredIf($isNew), 'string'],
        ]);

        $this->save('dnd_race_features', $key, $data);
    }

    private function saveBackground(array $row): void
    {
        $key = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'slug' => ['required', 'alpha_dash', 'max:100'],
        ]);
        $isNew = ! DB::table('dnd_backgrounds')->where($key)->exists();

        $data = $this->validate($row, [
            'background_name' => [$this->requiredIf($isNew), 'string', 'max:100'],
            'background_description' => ['sometimes', 'nullable', 'string'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $this->save('dnd_backgrounds', $key, $data);
    }

    private function saveToolGrant(array $row): void
    {
        $key = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'slug' => ['required', 'alpha_dash', 'max:100'],
        ]);
        $isNew = ! DB::table('dnd_tool_grants')->where($key)->exists();

        $data = $this->validate($row, [
            'applies_to' => ['sometimes', Rule::in(['always', 'starting', 'multiclass'])],
            'choose' => ['sometimes', 'integer', 'between:0,20'],
            'tools' => [$this->requiredIf($isNew), 'string'],
        ]);

        if (isset($row['class_slug']) === isset($row['race_slug'])) {
            $this->fail('fill in class_slug or race_slug, one of the two');
        }
        // Both are written, so a row that moves from a class to a race doesn't keep the old one.
        $data['class_id'] = isset($row['class_slug']) ? $this->classId($row) : null;
        $data['race_id'] = isset($row['race_slug']) ? $this->raceId($row) : null;

        if (isset($data['tools'])) {
            $tools = preg_split('/\s+/', $data['tools']);
            // Checked against our own list: the item catalog may not be synced yet.
            $known = [...array_column(ToolGroup::cases(), 'value'), ...ToolGroup::Any->slugs()];
            if ($unknown = array_diff($tools, $known)) {
                $this->fail('unknown tool "'.implode('", "', $unknown).'" (see App\Enums\ToolGroup)');
            }
            $data['tools'] = json_encode($tools);
        }

        $this->save('dnd_tool_grants', $key, $data);
    }

    private function saveEquipmentGrant(array $row): void
    {
        $key = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'slug' => ['required', 'alpha_dash', 'max:100'],
        ]);
        $isNew = ! DB::table('dnd_equipment_grants')->where($key)->exists();

        $data = $this->validate($row, [
            'applies_to' => ['sometimes', Rule::in(['always', 'starting', 'multiclass'])],
            'armor' => ['sometimes', 'nullable', 'string'],
            'weapons' => ['sometimes', 'nullable', 'string'],
        ]);

        if (isset($row['class_slug']) === isset($row['race_slug'])) {
            $this->fail('fill in class_slug or race_slug, one of the two');
        }
        $classId = isset($row['class_slug']) ? $this->classId($row) : null;
        $subclassId = isset($row['subclass_slug'])
            ? $this->subclassId($row, $classId ?? $this->fail('subclass_slug also needs class_slug'))
            : null;
        // All three are written, so a row that moves doesn't keep the old one.
        $data['class_id'] = $subclassId === null ? $classId : null;
        $data['subclass_id'] = $subclassId;
        $data['race_id'] = isset($row['race_slug']) ? $this->raceId($row) : null;

        if (array_key_exists('armor', $data) || $isNew) {
            $armor = $this->words($data['armor'] ?? null);
            if ($unknown = array_diff($armor, ['light-armor', 'medium-armor', 'heavy-armor', 'shield'])) {
                $this->fail('unknown armor "'.implode('", "', $unknown).'"');
            }
            $data['armor'] = json_encode($armor);
        }
        if (array_key_exists('weapons', $data) || $isNew) {
            $weapons = $this->words($data['weapons'] ?? null);
            // The catalog may not be synced yet, so weapons are checked against items.csv, which has
            // a description for every normal weapon.
            $known = [...array_column(WeaponGroup::cases(), 'value'), ...$this->itemSlugs()];
            if ($unknown = array_diff($weapons, $known)) {
                $this->fail('unknown weapon "'.implode('", "', $unknown).'" (see App\Enums\WeaponGroup and items.csv)');
            }
            $data['weapons'] = json_encode($weapons);
        }

        $this->save('dnd_equipment_grants', $key, $data);
    }

    private function saveEquipmentPack(array $row): void
    {
        $key = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'slug' => ['required', 'alpha_dash', 'max:100'],
        ]);
        $isNew = ! DB::table('dnd_equipment_packs')->where($key)->exists();

        $data = $this->validate($row, [
            'pack_name' => [$this->requiredIf($isNew), 'string', 'max:100'],
            'items' => [$this->requiredIf($isNew), 'string'],
        ]);
        if (isset($data['items'])) {
            $data['items'] = json_encode($this->itemList($data['items']));
        }

        $this->save('dnd_equipment_packs', $key, $data);
    }

    private function saveStartingEquipment(array $row): void
    {
        $key = ['class_id' => $this->classId($row)] + $this->validate($row, [
            'choice' => ['required', 'integer', 'between:1,20'],
            'option' => ['required', 'string', 'size:1'],
        ]);
        $isNew = ! DB::table('dnd_starting_equipment')->where($key)->exists();

        $data = $this->validate($row, [
            'if_proficient' => ['sometimes', 'boolean'],
            'gold' => ['sometimes', 'integer', 'between:0,10000'],
            'items' => ['sometimes', 'nullable', 'string'],
        ]);
        if (isset($data['if_proficient'])) {
            $data['if_proficient'] = filter_var($data['if_proficient'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('items', $data) || $isNew) {
            $items = $this->itemList($data['items'] ?? null);
            // Item slugs can't be checked here: the catalog is synced after the seeders. Groups can.
            foreach ($items as $entry) {
                if (preg_match('/^pick:([^*]+)/', $entry, $m) && StartingItemGroup::tryFrom($m[1]) === null) {
                    $this->fail("unknown group \"{$m[1]}\" (see App\\Enums\\StartingItemGroup)");
                }
            }
            $data['items'] = json_encode($items);
        }

        $this->save('dnd_starting_equipment', $key, $data);
    }

    // ---------------------------------------------------------------- shared helpers

    // "torch*10 rope" -> ["torch*10", "rope"], refusing anything that isn't slug or slug*number.
    /** @return list<string> */
    private function itemList(?string $cell): array
    {
        $items = $this->words($cell);
        if ($wrong = preg_grep('/^(pick:)?[a-z0-9-]+(\*[1-9]\d*)?$/', $items, PREG_GREP_INVERT)) {
            $this->fail('can\'t read "'.implode('", "', $wrong).'" (write slug or slug*10)');
        }

        return $items;
    }

    // "simple  longsword" -> ["simple", "longsword"]; an empty cell is an empty list.
    /** @return list<string> */
    private function words(?string $cell): array
    {
        return preg_split('/\s+/', $cell ?? '', flags: PREG_SPLIT_NO_EMPTY);
    }

    /** @var list<string>|null */
    private ?array $itemSlugs = null;

    // Always the real items.csv, also when a test points $path at its own files.
    /** @return list<string> */
    private function itemSlugs(): array
    {
        if ($this->itemSlugs === null) {
            $csv = new SplFileObject(database_path('data/rules/items.csv'));
            $csv->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
            // Column 2 is the slug.
            $this->itemSlugs = array_column(iterator_to_array($csv, false), 1);
        }

        return $this->itemSlugs;
    }

    /**
     * Reads one CSV file and hands each row to $handler as [column => value].
     * Line numbers in errors match what a spreadsheet shows (header = line 1).
     */
    private function import(string $file, callable $handler): void
    {
        $fullPath = $this->path.'/'.$file;
        if (! is_file($fullPath)) {
            return; // every file is optional
        }

        $csv = new SplFileObject($fullPath);
        // READ_CSV parses quoted cells, including line breaks inside quotes (long descriptions).
        $csv->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $header = null;
        $count = 0;
        foreach ($csv as $index => $cells) {
            // A fully blank line comes back as [null]; skip it.
            if ($cells === [null] || $cells === false) {
                continue;
            }

            if ($header === null) {
                // Excel adds an invisible "byte order mark" to the first cell; strip it or the
                // first column would be called "\u{FEFF}ruleset" instead of "ruleset".
                $cells[0] = preg_replace('/^\x{FEFF}/u', '', $cells[0]);
                $header = array_map(fn ($h) => strtolower(trim($h)), $cells);

                continue;
            }

            $line = $index + 1;
            if (count($cells) !== count($header)) {
                throw new RuntimeException("{$file} line {$line}: expected ".count($header).' columns, found '.count($cells).' (check for an unquoted comma).');
            }

            try {
                $handler($this->clean(array_combine($header, $cells)));
            } catch (ValidationException $e) {
                throw new RuntimeException("{$file} line {$line}: ".implode(' ', $e->validator->errors()->all()), previous: $e);
            } catch (RuntimeException $e) {
                throw new RuntimeException("{$file} line {$line}: ".$e->getMessage(), previous: $e);
            }
            $count++;
        }

        if ($count > 0) {
            $this->command?->info("{$file}: {$count} rows.");
        }
    }

    /**
     * Applies the cell rules: trims, drops empty cells ("leave as it is") and turns the word
     * NULL into a real null ("empty this value").
     */
    private function clean(array $row): array
    {
        $out = [];
        foreach ($row as $column => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $out[$column] = strtoupper($value) === 'NULL' ? null : $value;
        }

        return $out;
    }

    // CSV cells are always text; these columns are integers in the database.
    // (Only these: "ruleset" looks like a number but is a text column, and Postgres refuses
    // to compare text with an integer.)
    private const INTEGER_COLUMNS = ['hit_die', 'subclass_level', 'class_level', 'choose', 'choice', 'gold'];

    /**
     * Validates only the listed columns and returns them. Any other column in the row is
     * ignored here; each save method asks for the ones it needs.
     */
    private function validate(array $row, array $rules): array
    {
        $data = Validator::make($row, $rules)->validate();

        foreach (self::INTEGER_COLUMNS as $column) {
            if (isset($data[$column])) {
                $data[$column] = (int) $data[$column];
            }
        }

        return $data;
    }

    // New rows must have the columns the table can't do without; updates may skip them.
    private function requiredIf(bool $isNew): string
    {
        return $isNew ? 'required' : 'sometimes';
    }

    // Finds the class a child row points at via its "ruleset" + "class_slug" columns.
    private function classId(array $row): int
    {
        $parent = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'class_slug' => ['required', 'alpha_dash'],
        ]);

        return DB::table('dnd_classes')
            ->where(['ruleset' => $parent['ruleset'], 'slug' => $parent['class_slug']])
            ->value('class_id')
            ?? $this->fail("unknown class \"{$parent['class_slug']}\" in ruleset {$parent['ruleset']} (add it to classes.csv first)");
    }

    // A subclass of that class, via "subclass_slug".
    private function subclassId(array $row, int $classId): int
    {
        $slug = $this->validate($row, ['subclass_slug' => ['required', 'alpha_dash']])['subclass_slug'];

        return DB::table('dnd_subclasses')
            ->where(['class_id' => $classId, 'slug' => $slug])
            ->value('subclass_id')
            ?? $this->fail("unknown subclass \"{$slug}\" for class \"{$row['class_slug']}\" (add it to subclasses.csv first)");
    }

    // The same for races, via "ruleset" + "race_slug".
    private function raceId(array $row): int
    {
        $parent = $this->validate($row, [
            'ruleset' => ['required', Rule::in(self::RULESETS)],
            'race_slug' => ['required', 'alpha_dash'],
        ]);

        return DB::table('dnd_races')
            ->where(['ruleset' => $parent['ruleset'], 'slug' => $parent['race_slug']])
            ->value('race_id')
            ?? $this->fail("unknown race \"{$parent['race_slug']}\" in ruleset {$parent['ruleset']} (add it to races.csv first)");
    }

    /**
     * Insert-or-update on the key columns. Only the columns present in $data are written, which
     * is what makes "empty cell = keep the current value" work on updates.
     */
    private function save(string $table, array $key, array $data): void
    {
        $now = now();

        if (DB::table($table)->where($key)->exists()) {
            if ($data !== []) {
                DB::table($table)->where($key)->update($data + ['updated_at' => $now]);
            }

            return;
        }

        DB::table($table)->insert($key + $data + ['created_at' => $now, 'updated_at' => $now]);
    }

    private function fail(string $message): never
    {
        throw new RuntimeException($message);
    }
}
