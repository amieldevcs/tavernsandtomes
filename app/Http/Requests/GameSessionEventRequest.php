<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class GameSessionEventRequest extends FormRequest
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
            'log_type' => ['required', 'string', 'max:30'],
            'log_characters' => ['nullable', 'string', 'max:100'],
            'log_action' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string'],
            'round' => ['nullable', 'integer'],
            'details' => ['nullable', 'json']
        ];
    }
}
