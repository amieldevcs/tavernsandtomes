<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Enums\SessionEventType;
use Illuminate\Validation\Rule;

class UpdateGameSessionEventRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'log_type' => ['sometimes', 'required', Rule::enum(SessionEventType::class)],
            'log_action' => ['sometimes', 'required', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string'],
            'round' => ['sometimes', 'nullable', 'string'],
            'details' => ['sometimes', 'nullable', 'array']
        ];
    }
}
