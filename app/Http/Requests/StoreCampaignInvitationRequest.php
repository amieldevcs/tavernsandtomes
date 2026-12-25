<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCampaignInvitationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Only campaign admins can invite (CampaignPolicy::manageMembers).
        return $this->user()->can('manageMembers', $this->route('campaign'));
    }

    // Runs BEFORE validation: trim and lowercase every email so "Bob@X.com " == "bob@x.com".
    protected function prepareForValidation(): void
    {
        $emails = $this->input('emails');

        if (is_array($emails)) {
            $this->merge([
                'emails' => array_map(
                    fn ($email) => is_string($email) ? mb_strtolower(trim($email)) : $email,
                    $emails,
                ),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'emails' => ['required', 'array', 'min:1', 'max:10'],
            'emails.*' => ['required', 'string', 'email:rfc', 'max:255', 'distinct'],
        ];
    }
}
