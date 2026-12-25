<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\NoteColor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

// Used for both creating (POST) and editing (PATCH) a diary entry.
class CharacterNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageNotes', $this->route('character'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // "sometimes" on PATCH = only check a field that was sent, so a partial edit works.
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:20000'],
            'color' => ['nullable', Rule::enum(NoteColor::class)],
            'entry_date' => [$required, 'date_format:Y-m-d'],
        ];
    }
}
