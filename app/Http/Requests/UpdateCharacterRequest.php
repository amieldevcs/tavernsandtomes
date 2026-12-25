<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Ability;
use App\Enums\Skill;
use App\Models\Character;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PATCH /characters/{character} - edits from the character sheet.
 *
 * Every rule starts with "sometimes": each part of the sheet saves on its own and sends only
 * its own fields, so a missing field means "leave it as it is", not "empty it".
 *
 * proficiency_bonus and armor class are not accepted: the first is computed from the level,
 * the second will come from the equipped items.
 */
class UpdateCharacterRequest extends FormRequest
{
    public function character(): Character
    {
        return $this->route('character');
    }

    public function authorize(): bool
    {
        return Gate::allows('update', $this->character());
    }

    // A subclass belongs to one class. If only the class is sent, the old subclass can't stay.
    protected function prepareForValidation(): void
    {
        if ($this->has('class_id') && ! $this->has('subclass_id')
            && (int) $this->input('class_id') !== $this->character()->class_id) {
            $this->merge(['subclass_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $character = $this->character();
        // Taken from the current race rather than the campaign: a character may have no campaign.
        $ruleset = $character->race->ruleset;

        return [
            'race_id' => ['sometimes', 'required', 'integer', Rule::exists('dnd_races', 'race_id')
                ->where('ruleset', $ruleset)
                ->where('is_selectable', true)],
            'alignment' => ['sometimes', 'required', 'string', 'max:100'],
            // null = back to the race's own languages. Free text, so a homebrew language fits.
            'languages' => ['sometimes', 'nullable', 'array', 'max:30'],
            'languages.*' => ['required', 'string', 'max:50', 'distinct:ignore_case'],

            'class_id' => ['sometimes', 'required', 'integer', Rule::exists('dnd_classes', 'class_id')
                ->where('ruleset', $ruleset)],
            // Must belong to the class: the one being sent, or the current one.
            'subclass_id' => ['sometimes', 'nullable', 'integer', Rule::exists('dnd_subclasses', 'subclass_id')
                ->where('class_id', (int) $this->input('class_id', $character->class_id))],
            // The TOTAL level. How it's divided over the classes is checked in after().
            'level' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],

            // What the player rolled; null = back to the standard average. The limit uses the
            // SAVED level, classes and constitution: the sheet never sends those together with this.
            'max_hit_points' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.($character->highestHitPoints() ?? 0)],

            // Tools picked, per grant (see Character::toolProficiencies()). item_ids is the complete
            // list for that grant; fewer than allowed is fine, so picks can be made one by one.
            // Which tools are allowed is checked in after().
            'tool_choices' => ['sometimes', 'array', 'max:20'],
            'tool_choices.*.grant_id' => ['required', 'integer', 'distinct'],
            'tool_choices.*.item_ids' => ['present', 'array', 'max:20'],
            'tool_choices.*.item_ids.*' => ['required', 'integer'],

            // Every extra class, as one complete list ([] = back to a single class).
            'multiclasses' => ['sometimes', 'array', 'max:11'],
            'multiclasses.*.class_id' => ['required', 'integer', 'distinct', Rule::exists('dnd_classes', 'class_id')
                ->where('ruleset', $ruleset)],
            // forEach gives each row its own rule: the subclass must belong to THAT row's class.
            'multiclasses.*.subclass_id' => Rule::forEach(fn ($value, string $attribute) => [
                'nullable', 'integer', Rule::exists('dnd_subclasses', 'subclass_id')
                    ->where('class_id', (int) $this->input(str_replace('subclass_id', 'class_id', $attribute))),
            ]),
            'multiclasses.*.level' => ['required', 'integer', 'min:1', 'max:19'],

            // Abilities & Skills. 1-30 is the rulebook's full range: creation stops at 25, but
            // level-ups, magic items and curses move a score further over a campaign.
            ...collect(Ability::cases())->mapWithKeys(fn (Ability $a) => [
                $a->column() => ['sometimes', 'required', 'integer', 'min:1', 'max:30'],
            ]),

            // Proficiency and expertise lists come in pairs (present_with): expertise only makes
            // sense on something you're proficient in, and that is checked against the list in the
            // same request. "present", not "required", so an empty list [] is accepted.
            'saving_throw_proficiencies' => ['present_with:saving_throw_expertise', 'array'],
            'saving_throw_proficiencies.*' => ['distinct', Rule::enum(Ability::class)],
            'saving_throw_expertise' => ['present_with:saving_throw_proficiencies', 'array'],
            'saving_throw_expertise.*' => ['distinct', Rule::enum(Ability::class), 'in_array:saving_throw_proficiencies.*'],
            'skill_proficiencies' => ['present_with:skill_expertise', 'array'],
            'skill_proficiencies.*' => ['distinct', Rule::enum(Skill::class)],
            'skill_expertise' => ['present_with:skill_proficiencies', 'array'],
            'skill_expertise.*' => ['distinct', Rule::enum(Skill::class), 'in_array:skill_proficiencies.*'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'max_hit_points.max' => 'The highest possible is :max: every hit die at its best roll plus constitution.',
        ];
    }

    /**
     * Checks across fields, where a field that wasn't sent counts with its current value.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Don't do sums on values that already failed their own rule.
                if ($validator->errors()->hasAny(['level', 'class_id', 'multiclasses', 'multiclasses.*'])) {
                    return;
                }

                $character = $this->character();
                $extra = $this->has('multiclasses')
                    ? collect($this->input('multiclasses'))
                    : $character->multiclasses->map->only(['class_id', 'level']);

                // The starting class keeps at least one level: you can't un-start a class.
                $minimum = $extra->sum(fn (array $m) => (int) $m['level']) + 1;
                if ((int) $this->input('level', $character->level) < $minimum) {
                    $validator->errors()->add('level', "The other classes already use the levels: the total must be at least {$minimum}.");
                }

                $startingClass = (int) $this->input('class_id', $character->class_id);
                if ($extra->contains(fn (array $m) => (int) $m['class_id'] === $startingClass)) {
                    $validator->errors()->add('class_id', 'The character already has this class.');
                }
            },
            // Uses the SAVED race and classes: the sheet never sends those together with tools.
            function (Validator $validator): void {
                if (! $this->has('tool_choices') || $validator->errors()->hasAny(['tool_choices', 'tool_choices.*'])) {
                    return;
                }

                $entries = $this->character()->toolProficiencies()->keyBy(fn (array $e) => $e['grant']->tool_grant_id);
                // What every grant holds after this request: grant id => item ids.
                $after = $entries->map(fn (array $e) => $e['tools']->pluck('id')->filter()->all())->all();

                foreach ($this->input('tool_choices') as $i => $choice) {
                    $entry = $entries->get((int) $choice['grant_id']);
                    $ids = array_map(intval(...), $choice['item_ids']);
                    $error = match (true) {
                        $entry === null || $entry['grant']->choose === 0 => 'This character has no such choice of tools.',
                        count($ids) > $entry['grant']->choose => "Choose at most {$entry['grant']->choose}.",
                        array_diff($ids, $entry['options']->pluck('id')->all()) !== [] => "{$entry['source']} doesn't offer this tool.",
                        default => null,
                    };
                    if ($error !== null) {
                        $validator->errors()->add("tool_choices.{$i}.item_ids", $error);

                        return;
                    }
                    $after[(int) $choice['grant_id']] = $ids;
                }

                // Proficient twice does nothing, so a double pick would be a wasted choice.
                $all = array_merge(...array_values($after));
                if (count($all) !== count(array_unique($all))) {
                    $validator->errors()->add('tool_choices', 'The character is already proficient with one of these tools.');
                }
            },
        ];
    }
}
