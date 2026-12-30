<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndSpell;
use App\Models\Rules\DndSpellGrant;
use App\Models\Rules\DndSubclass;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Our own spell data, put on top of what the API gives. The API only has the free rules (SRD), so
 * without this a Warlock has no Hex, an Artificer no spells at all, and no subclass its spells.
 *
 *  spells.csv        Spells the API doesn't have, and corrections to those it does. An empty
 *                    `ruleset` counts for both. Descriptions are our own summaries, not book text.
 *  class_spells.csv  Adds spells to a class's list. Several rows per class are fine.
 *  spell_grants.csv  Spells a class or subclass gives (empty subclass_slug = the class itself).
 *
 * Lists of spells are slugs with spaces between. SpellImporter applies this after every import.
 */
class SpellExtras
{
    // A property so tests can point it at their own files.
    public string $path;

    public function __construct()
    {
        $this->path = database_path('data/rules');
    }

    /** @return list<string> Rows that name something we don't have: worth telling, not worth stopping for. */
    public function apply(string $ruleset): array
    {
        return DB::transaction(function () use ($ruleset): array {
            $classes = DndClass::where('ruleset', $ruleset)->pluck('class_id', 'slug');
            $warnings = $this->saveSpells($ruleset, $classes);
            // After the spells, because the lists below name the new ones too.
            $spells = DndSpell::where('ruleset', $ruleset)->pluck('spell_id', 'slug');

            return [...$warnings, ...$this->saveClassSpells($ruleset, $classes, $spells), ...$this->saveGrants($ruleset, $classes, $spells)];
        });
    }

    private function saveSpells(string $ruleset, Collection $classes): array
    {
        $warnings = [];
        foreach ($this->rows('spells.csv', $ruleset) as $line => $row) {
            $spell = DndSpell::firstOrNew(['ruleset' => $ruleset, 'slug' => $row['slug'] ?? '']);
            // A row without a level only corrects a spell. If the spell isn't there, it's a typo.
            if (! $spell->exists && ! isset($row['level'])) {
                $warnings[] = "spells.csv line {$line}: no {$ruleset} spell \"{$spell->slug}\".";

                continue;
            }

            $new = $spell->exists ? 'sometimes' : 'required';
            $data = $this->validate('spells.csv', $line, $row, [
                'slug' => ['required', 'alpha_dash', 'max:100'],
                'spell_name' => [$new, 'string', 'max:100'],
                'level' => [$new, 'integer', 'between:0,9'],
                'school' => [$new, 'string', 'max:50'],
                'casting_time' => [$new, 'string', 'max:255'],
                'range' => [$new, 'string', 'max:255'],
                'components' => [$new, 'string', 'max:20'],
                'material' => ['sometimes', 'nullable', 'string'],
                'duration' => [$new, 'string', 'max:255'],
                'concentration' => ['sometimes', 'boolean'],
                'ritual' => ['sometimes', 'boolean'],
                'damage' => ['sometimes', 'nullable', 'json'],
                'save_ability' => ['sometimes', 'nullable', Rule::in(['str', 'dex', 'con', 'int', 'wis', 'cha'])],
                'save_success' => ['sometimes', 'nullable', Rule::in(['half'])],
                'attack_type' => ['sometimes', 'nullable', Rule::in(['melee', 'ranged'])],
                'description' => [$new, 'string'],
                'higher_level' => ['sometimes', 'nullable', 'string'],
                'source' => ['sometimes', 'nullable', 'string', 'max:100'],
            ]);
            if (isset($data['damage'])) {
                // The model turns the array back into JSON when saving.
                $data['damage'] = json_decode($data['damage'], true);
            }
            $spell->fill($data)->save();

            // Only spells of our own have classes here, so sync() can't remove one from the API.
            if (isset($row['classes'])) {
                [$ids, $unknown] = $this->ids($row['classes'], $classes);
                $spell->classes()->sync($ids);
                array_push($warnings, ...array_map(fn ($slug) => "spells.csv line {$line}: no {$ruleset} class \"{$slug}\".", $unknown));
            }
        }

        return $warnings;
    }

    private function saveClassSpells(string $ruleset, Collection $classes, Collection $spells): array
    {
        $warnings = [];
        foreach ($this->rows('class_spells.csv', $ruleset) as $line => $row) {
            $class = DndClass::find($classes[$row['class_slug'] ?? ''] ?? null);
            [$ids, $unknown] = $this->ids($row['spells'] ?? '', $spells);
            $class?->spells()->syncWithoutDetaching($ids);
            array_push($warnings, ...$this->unknown('class_spells.csv', $line, $class !== null, $unknown));
        }

        return $warnings;
    }

    private function saveGrants(string $ruleset, Collection $classes, Collection $spells): array
    {
        $subclasses = DndSubclass::whereIn('class_id', $classes->values())->get();
        // Nothing points at these rows, so writing them again also takes out deleted ones.
        DndSpellGrant::whereIn('class_id', $classes->values())->orWhereIn('subclass_id', $subclasses->modelKeys())->delete();

        $warnings = [];
        $grants = [];
        foreach ($this->rows('spell_grants.csv', $ruleset) as $line => $row) {
            $data = $this->validate('spell_grants.csv', $line, $row, [
                'class_slug' => ['required', 'string'],
                'subclass_slug' => ['sometimes', 'string'],
                'class_level' => ['required', 'integer', 'between:1,20'],
                'kind' => ['required', Rule::in(['prepared', 'expanded'])],
                'variant' => ['sometimes', 'alpha_dash', 'max:30'],
                'spells' => ['required', 'string'],
            ]);
            $classId = $classes[$data['class_slug']] ?? null;
            $subclassId = isset($data['subclass_slug'])
                ? $subclasses->where('class_id', $classId)->firstWhere('slug', $data['subclass_slug'])?->subclass_id
                : null;
            $found = isset($data['subclass_slug']) ? $subclassId !== null : $classId !== null;
            [$ids, $unknown] = $this->ids($data['spells'], $spells);
            array_push($warnings, ...$this->unknown('spell_grants.csv', $line, $found, $unknown));
            if (! $found) {
                continue;
            }

            foreach ($ids as $spellId) {
                $grants[] = [
                    'class_id' => $subclassId ? null : $classId,
                    'subclass_id' => $subclassId,
                    'spell_id' => $spellId,
                    'class_level' => (int) $data['class_level'],
                    'kind' => $data['kind'],
                    'variant' => $data['variant'] ?? null,
                ];
            }
        }
        DndSpellGrant::insert($grants);

        return $warnings;
    }

    // ---- Helpers ------------------------------------------------------------------------------

    /** @return array<int, array<string, ?string>> the rows of a file that count for this ruleset */
    private function rows(string $file, string $ruleset): array
    {
        return array_filter(RulesCsv::rows("{$this->path}/{$file}"), fn (array $row) => ($row['ruleset'] ?? $ruleset) === $ruleset);
    }

    /** @return array{0: list<int>, 1: list<string>} the ids of the slugs in a cell, and the slugs that don't exist */
    private function ids(string $cell, Collection $known): array
    {
        $slugs = collect(preg_split('/\s+/', $cell, flags: PREG_SPLIT_NO_EMPTY));

        return [$known->only($slugs)->values()->all(), $slugs->diff($known->keys())->values()->all()];
    }

    /** @return list<string> */
    private function unknown(string $file, int $line, bool $ownerFound, array $spells): array
    {
        return [
            ...($ownerFound ? [] : ["{$file} line {$line}: unknown class or subclass."]),
            ...($spells ? ["{$file} line {$line}: unknown spell \"".implode('", "', $spells).'".'] : []),
        ];
    }

    private function validate(string $file, int $line, array $row, array $rules): array
    {
        $validator = Validator::make($row, $rules);
        if ($validator->fails()) {
            throw new RuntimeException("{$file} line {$line}: ".implode(' ', $validator->errors()->all()));
        }

        return $validator->validated();
    }
}
