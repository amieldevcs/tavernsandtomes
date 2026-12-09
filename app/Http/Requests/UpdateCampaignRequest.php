<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCampaignRequest extends FormRequest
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
            'campaign_name' => ['sometimes', 'required', 'string', 'max:255'],
            'ruleset' => ['sometimes', 'in:2014'],
            'campaign_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:campaign_start_date'],            
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
