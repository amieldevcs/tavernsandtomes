<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Ability;
use App\Enums\Skill;
use App\Models\Campaign;
use App\Services\Dnd\StartingEquipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /campaigns/{campaign}/characters
 *
 * One request for the whole step form: the web app collects every step locally and sends
 * it once on "Create Character", so a half-finished character never exists in the database.
 *
 * Sent as multipart/form-data (not JSON) because it can carry the two image files.
 * That has two side effects handled below: numbers arrive as strings ("integer" accepts
 * numeric strings), and an EMPTY list can't be expressed in form-data at all, so the
 * field is simply missing; prepareForValidation() turns "missing" back into [].
 */
class StoreCharacterRequest extends FormRequest
{
    public function campaign(): Campaign
    {
        return $this->route('campaign');
    }

    // Any member of the campaign may create their own character (view = isMember).
    public function authorize(): bool
    {
        return Gate::allows('view', $this->campaign());
    }

    // Runs before rules(). Missing proficiency lists = "none picked" (see the note above).
    protected function prepareForValidation(): void
    {
        $lists = ['saving_throw_proficiencies', 'saving_throw_expertise', 'skill_proficiencies', 'skill_expertise'];

        $this->merge(collect($lists)
            ->filter(fn (string $key) => ! $this->has($key))
            ->mapWithKeys(fn (string $key) => [$key => []])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Table rule for a NEW character: every score between 5 and 25 (the rulebook allows
        // 1-30, but creation never needs the extremes). The web form uses the same limits
        // (SCORE_MIN / SCORE_MAX in src/lib/abilities.ts): keep both in step.
        $score = ['required', 'integer', 'min:5', 'max:25'];

        // Race and class must come from the campaign's ruleset: a 2014 campaign can't get a
        // 2024 Ranger (they're different rows with different rules).
        $ruleset = $this->campaign()->ruleset;

        return [
            // Step 1: Character
            'character_name' => ['required', 'string', 'max:255'],
            // exists(...)->where(...): the id must be a real row matching these conditions.
            // is_selectable: group rows like plain "Dwarf" can't be picked, only "Dwarf (Hill)".
            'race_id' => ['required', 'integer', Rule::exists('dnd_races', 'race_id')
                ->where('ruleset', $ruleset)
                ->where('is_selectable', true)],
            'alignment' => ['required', 'string', 'max:100'],
            'character_biography' => ['nullable', 'string', 'max:20000'],
            'class_id' => ['required', 'integer', Rule::exists('dnd_classes', 'class_id')
                ->where('ruleset', $ruleset)],
            // Optional (most classes pick it at level 3), but if sent it must belong to the
            // chosen class: no Champion Wizards.
            'subclass_id' => ['nullable', 'integer', Rule::exists('dnd_subclasses', 'subclass_id')
                ->where('class_id', (int) $this->input('class_id'))],

            // Step 2: Skills
            'strength' => $score,
            'dexterity' => $score,
            'constitution' => $score,
            'intelligence' => $score,
            'wisdom' => $score,
            'charisma' => $score,

            // "present" (not "required") so an empty list [] is accepted: a character may
            // have no proficiencies picked yet. distinct stops ["str", "str"].
            'saving_throw_proficiencies' => ['present', 'array'],
            'saving_throw_proficiencies.*' => ['distinct', Rule::enum(Ability::class)],
            // Like skills: expertise only on a saving throw you're already proficient in.
            'saving_throw_expertise' => ['present', 'array'],
            'saving_throw_expertise.*' => ['distinct', Rule::enum(Ability::class), 'in_array:saving_throw_proficiencies.*'],
            'skill_proficiencies' => ['present', 'array'],
            'skill_proficiencies.*' => ['distinct', Rule::enum(Skill::class)],
            // Expertise only makes sense on a skill you're already proficient in, so each
            // key must also appear in skill_proficiencies (in_array checks the other list).
            'skill_expertise' => ['present', 'array'],
            'skill_expertise.*' => ['distinct', Rule::enum(Skill::class), 'in_array:skill_proficiencies.*'],

            // Starting items. Optional; whether the choices fit the class is checked while saving.
            ...StartingEquipment::rules(),

            // Step 5: images. "image" + mimes checks the real file content, not just the
            // name. No SVG: it can carry scripts. max is in kilobytes (2 MB each): Vercel refuses
            // requests over 4.5 MB, and both pictures can come in one request.
            'character_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'profile_picture' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * Checks that need the database, run after the rules above pass.
     * One character per player per campaign: a friendly 422 here, while the unique index
     * on (campaign_id, user_id) is the hard guarantee if two requests race.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $exists = $this->campaign()->characters()
                    ->where('user_id', $this->user()->id)
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('character_name', 'You already have a character in this campaign.');
                }
            },
        ];
    }
}
