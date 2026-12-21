<?php

namespace App\Http\Requests;

use App\Enums\Ability;
use App\Enums\Skill;
use App\Models\Character;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
            'level' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],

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
}
