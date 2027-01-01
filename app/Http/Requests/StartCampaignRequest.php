<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartCampaignRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // checks if the user 'can' [start] via the CampaignPolicy
        return $this->user()->can('start', $this->route('campaign'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The DM must be an active member of THIS campaign
            'assigned_dungeon_master' => [
                'required',
                'integer',
                Rule::exists('campaign_members', 'user_id')
                    ->where( 'campaign_id', $this->route('campaign')->getKey() )
                    ->whereNull('left_at')
            ],
            // Optional: any number of members, the DM and admins too. Left out = nobody's flag changes.
            'story_writers' => ['sometimes', 'array'],
            'story_writers.*' => [
                'integer',
                'distinct',
                Rule::exists('campaign_members', 'user_id')
                    ->where( 'campaign_id', $this->route('campaign')->getKey() )
                    ->whereNull('left_at')
            ],
            // Optional. Defaults to today when left out
            'campaign_start_date' => ['nullable', 'date_format:Y-m-d']
        ];
    }
}
