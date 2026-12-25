<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetCurrentCampaignRequest extends FormRequest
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
            'campaign_id' => [
                'required',
                'string',
                
                Rule::exists('campaigns', 'campaign_id')->whereNull('deleted_at'), // 1. camp exists and not soft deleted
                Rule::exists('campaign_members', 'campaign_id') // 2. THIS user is an active member. Stranger can't learn whether someone else's campaign id exists
                    ->where('user_id', $this->user()->id)
                    ->whereNull('left_at')
            ]
        ];
    }
}
