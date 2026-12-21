<?php

namespace App\Http\Requests;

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
        ];
    }
}
