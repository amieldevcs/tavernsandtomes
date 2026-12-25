<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCampaignRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        // Was `return true`, which let ANY logged-in user edit ANY campaign.
        // Now CampaignPolicy::update decides: admins only, and only before the campaign starts.
        // Gate::inspect returns the policy's Response (not just true/false), so the 403 keeps
        // its message, e.g. "A campaign cannot be edited after it has started."
        return Gate::inspect('update', $this->route('campaign'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
       return [
            // "sometimes" = only validated (and saved) when sent, so PATCH can change one field.
            'campaign_name' => ['sometimes', 'required', 'string', 'max:255'],
            // Same choices as the create form (the UI offers both rulesets).
            'ruleset' => ['sometimes', 'in:2014,2024'],
            // Required on create, so it may not be blanked out on edit either.
            'description' => ['sometimes', 'required', 'string', 'max:2000'],
            // campaign_start_date / assigned_dungeon_master are NOT editable here: Start Campaign owns them.
            // campaign_end_date was removed: editing is locked after start, so an end date
            // could never be set through this form. It belongs to a future "End campaign" action.
        ];
    }
}
