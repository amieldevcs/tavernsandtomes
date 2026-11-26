<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class StoreCampaignRequest extends FormRequest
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
            'campaign_name' => ['required', 'string', 'max:255'],
            'ruleset' => ['sometimes', 'in:2014'],
            'created_by' => ['required', 'string', 'max:255'],
            'campaign_start_date' => ['required', 'date_format:Y-m-d'],
            'campaign_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:campaign_start_date'],
            'assigned_dungeon_master' => ['required', 'integer'],
            // 'creator_role' => ['sometimes', Rule::in(['dm', 'player'])],
        ];
    }
}
