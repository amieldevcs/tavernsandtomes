<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\CharacterSpell;
use App\Models\OwnedItem;
use App\Models\Rules\DndCondition;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndSpell;
use App\Models\Rules\DndSpellGrant;
use App\Models\Rules\RulesOverride;
use App\Models\SessionItemMove;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changes the compendium of ALL campaigns: the shared items, spells and conditions.
 *
 * (What one campaign changes for itself is App\Services\Inventory\CampaignCatalog.)
 *
 * Every change is also kept in rules_overrides, and apply() puts them back after a sync.
 */
class GlobalCompendium
{
    // The names are also the data sets of dnd:sync-rules.
    public const TYPES = ['items' => DndItem::class, 'spells' => DndSpell::class, 'conditions' => DndCondition::class];

    public const NAMES = ['items' => 'item_name', 'spells' => 'spell_name', 'conditions' => 'condition_name'];

    public const SCHOOLS = ['Abjuration', 'Conjuration', 'Divination', 'Enchantment', 'Evocation', 'Illusion', 'Necromancy', 'Transmutation'];

    // Fields that live in a table of their own: weapon_damage_dice is damage_dice of weaponStats.
    private const PARTS = ['weapon_' => 'weaponStats', 'armor_' => 'armorStats'];

    /**
     * Which fields can be changed, and what is allowed in them. Everything is "sometimes": a request
     * only has to send what it changes.
     *
     * An item's category and bonuses are left out. The category decides which other tables an item
     * has, and bonuses are kept in items.csv.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $type): array
    {
        $dice = ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\d+(d\d+)?( ?\+ ?\d+(d\d+)?)*$/']; // "2d6", "1d8+1", "1"
        $text = ['sometimes', 'nullable', 'string', 'max:20000'];
        $line = ['sometimes', 'required', 'string', 'max:255'];
        $range = ['sometimes', 'nullable', 'integer', 'between:0,10000'];

        return match ($type) {
            'items' => [
                'item_name' => ['sometimes', 'required', 'string', 'max:150'],
                'rarity' => ['sometimes', 'nullable', Rule::in([...ItemImporter::RARITIES, 'varies', 'unique'])],
                'is_magical' => ['sometimes', 'required', 'boolean'],
                'requires_attunement' => ['sometimes', 'required', 'boolean'],
                'attunement_by' => ['sometimes', 'nullable', 'string', 'max:255'],
                'cost_cp' => ['sometimes', 'nullable', 'integer', 'between:0,2000000000'],
                'weight' => ['sometimes', 'nullable', 'numeric', 'between:0,99999'],
                'description' => $text,
                'weapon_damage_dice' => $dice,
                'weapon_two_handed_damage_dice' => $dice,
                'weapon_range_normal' => $range,
                'weapon_range_long' => $range,
                'armor_base_ac' => ['sometimes', 'required', 'integer', 'between:0,30'],
                'armor_max_dex_bonus' => ['sometimes', 'nullable', 'integer', 'between:0,10'],
                'armor_strength_required' => ['sometimes', 'nullable', 'integer', 'between:0,30'],
                'armor_stealth_disadvantage' => ['sometimes', 'required', 'boolean'],
            ],
            'spells' => [
                'spell_name' => ['sometimes', 'required', 'string', 'max:100'],
                'level' => ['sometimes', 'required', 'integer', 'between:0,9'],
                'school' => ['sometimes', 'required', Rule::in(self::SCHOOLS)],
                'casting_time' => $line,
                'range' => $line,
                'components' => ['sometimes', 'required', 'string', 'max:20'],
                'material' => $text,
                'duration' => $line,
                'concentration' => ['sometimes', 'required', 'boolean'],
                'ritual' => ['sometimes', 'required', 'boolean'],
                'attack_type' => ['sometimes', 'nullable', Rule::in(['melee', 'ranged'])],
                'save_ability' => ['sometimes', 'nullable', Rule::in(['str', 'dex', 'con', 'int', 'wis', 'cha'])],
                'save_success' => ['sometimes', 'nullable', Rule::in(['half'])],
                'description' => ['sometimes', 'required', 'string', 'max:20000'],
                'higher_level' => $text,
            ],
            'conditions' => [
                'condition_name' => ['sometimes', 'required', 'string', 'max:50'],
                'description' => ['sometimes', 'required', 'string', 'max:20000'],
            ],
        };
    }

    /**
     * What a row has now. The weapon fields are only there for a weapon, the armor ones only for armor.
     *
     * @return array<string, mixed>
     */
    public function values(string $type, Model $row): array
    {
        $values = [];
        foreach (array_keys(self::rules($type)) as $field) {
            [$owner, $column] = $this->place($row, $field);
            if ($owner) {
                $values[$field] = $owner->{$column};
            }
        }

        return $values;
    }

    /** @param array<string, mixed> $data validated with rules() */
    public function update(string $type, Model $row, array $data, User $user): void
    {
        DB::transaction(function () use ($type, $row, $data, $user): void {
            $override = $this->overrideFor($type, $row);
            $changes = $override->changes;
            $original = $override->original;

            foreach ($this->values($type, $row) as $field => $current) {
                if (! array_key_exists($field, $data) || $this->same($data[$field], $current)) {
                    continue;
                }
                // Only the first time: after that, "current" is our own earlier edit.
                if (! array_key_exists($field, $changes)) {
                    $original[$field] = $current;
                }
                $changes[$field] = $data[$field];
                // Changed back by hand: then it isn't an edit any more.
                if ($this->same($data[$field], $original[$field])) {
                    unset($changes[$field], $original[$field]);
                }
                $this->set($row, $field, $data[$field]);
            }

            $override->fill([
                'name' => $row->{self::NAMES[$type]}, 'changes' => $changes, 'original' => $original, 'edited_by' => $user->id,
            ]);
            $changes ? $override->save() : ($override->exists && $override->delete());
        });
    }

    // Back to what the rules say, right away.
    public function reset(string $type, Model $row): void
    {
        DB::transaction(function () use ($type, $row): void {
            $override = $this->overrideFor($type, $row);
            foreach ($override->original as $field => $value) {
                $this->set($row, $field, $value);
            }
            if ($override->exists) {
                $override->delete();
            }
        });
    }

    /** @throws ValidationException when something still uses it */
    public function delete(string $type, Model $row, User $user): void
    {
        DB::transaction(function () use ($type, $row, $user): void {
            if ($reason = $this->usedBy($type, $row)) {
                throw ValidationException::withMessages(['delete' => $row->{self::NAMES[$type]}." can't be deleted: {$reason}."]);
            }
            $this->overrideFor($type, $row)
                ->fill(['name' => $row->{self::NAMES[$type]}, 'is_deleted' => true, 'edited_by' => $user->id])->save();
            $row->delete();
        });
    }

    /**
     * Puts every change back on top of freshly imported rules. dnd:sync-rules calls this after each
     * data set.
     *
     * @return list<string> what couldn't be done: worth telling, not worth stopping for
     */
    public function apply(string $type, string $ruleset): array
    {
        $warnings = [];
        foreach (RulesOverride::where(['type' => $type, 'ruleset' => $ruleset])->get() as $override) {
            $row = self::TYPES[$type]::where(['ruleset' => $ruleset, 'slug' => $override->slug])->first();
            if ($row === null) {
                continue; // still deleted, or the rules don't have it any more
            }

            if ($override->is_deleted) {
                // Somebody can have picked it in the minutes it was back.
                if ($reason = $this->usedBy($type, $row)) {
                    $warnings[] = "{$ruleset} {$override->name} was deleted in the admin panel, but it stays: {$reason}.";
                } else {
                    $row->delete();
                }

                continue;
            }

            DB::transaction(function () use ($type, $row, $override): void {
                $original = $override->original;
                foreach (array_intersect_key($this->values($type, $row), $override->changes) as $field => $imported) {
                    // The import wrote the rules' own value, which may be newer than the one we kept.
                    // Is it equal to our edit? Then the import probably didn't touch this field.
                    if (! $this->same($imported, $override->changes[$field])) {
                        $original[$field] = $imported;
                    }
                    $this->set($row, $field, $override->changes[$field]);
                }
                $override->update(['original' => $original]);
            });
        }

        return $warnings;
    }

    /**
     * Why a row can't be deleted, or null when nothing uses it. The database would refuse some of
     * these with an error, but would quietly take the rest along: the spells characters picked, and
     * the versions campaigns made of an item.
     */
    private function usedBy(string $type, Model $row): ?string
    {
        $id = $row->getKey();

        return match ($type) {
            'items' => match (true) {
                OwnedItem::where('item_id', $id)->orWhere('magic_type_id', $id)->exists() => 'it is in an inventory',
                SessionItemMove::where('item_id', $id)->orWhere('magic_type_id', $id)->exists() => 'it is in a session log',
                DndItem::homebrew()->where('replaces_item_id', $id)->exists() => 'a campaign has its own version of it',
                $this->isNamedByRules($row->slug, $row->ruleset) => 'a class or race starts with it, or a pack contains it',
                default => null,
            },
            'spells' => match (true) {
                CharacterSpell::where('spell_id', $id)->exists() => 'a character has picked it',
                DndSpellGrant::where('spell_id', $id)->exists() => 'a class or subclass gives it',
                default => null,
            },
            'conditions' => null,
        };
    }

    // These tables name items by slug inside a JSON list: ["backpack", "torch*10"].
    private function isNamedByRules(string $slug, string $ruleset): bool
    {
        // Slugs are letters, digits and dashes, so there is nothing to escape in the pattern.
        $named = fn (string $table, string $column) => DB::table($table)->whereRaw("{$column}::text ~ ?", ['"'.$slug.'(\*\d+)?"']);

        return $named('dnd_equipment_packs', 'items')->where('ruleset', $ruleset)->exists()
            || $named('dnd_tool_grants', 'tools')->where('ruleset', $ruleset)->exists()
            || $named('dnd_equipment_grants', 'weapons')->where('ruleset', $ruleset)->exists()
            || $named('dnd_starting_equipment', 'dnd_starting_equipment.items')
                ->whereIn('class_id', DB::table('dnd_classes')->where('ruleset', $ruleset)->select('class_id'))->exists();
    }

    private function overrideFor(string $type, Model $row): RulesOverride
    {
        return RulesOverride::firstOrNew(['type' => $type, 'ruleset' => $row->ruleset, 'slug' => $row->slug]);
    }

    /** @return array{0: ?Model, 1: string} the row a field is in (null: this item has no such row) and its column */
    private function place(Model $row, string $field): array
    {
        if ($row instanceof DndItem) {
            foreach (self::PARTS as $prefix => $relation) {
                if (str_starts_with($field, $prefix)) {
                    return [$row->{$relation}, substr($field, strlen($prefix))];
                }
            }
        }

        return [$row, $field];
    }

    private function set(Model $row, string $field, mixed $value): void
    {
        [$owner, $column] = $this->place($row, $field);
        $owner?->update([$column => $value]);
    }

    // Postgres gives a weight as "3.00" and a form sends 3. That's no change.
    private function same(mixed $a, mixed $b): bool
    {
        return is_numeric($a) && is_numeric($b) ? (float) $a === (float) $b : $a === $b;
    }
}
