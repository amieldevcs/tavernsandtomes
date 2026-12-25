<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

// POST /campaigns/{campaign}/guild (multipart/form-data, because it can carry the emblem).
class CampaignGuildRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Campaign admins and story writers, before and after the campaign starts.
        return Gate::allows('manageGuild', $this->route('campaign'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // "present": the form always sends it. Empty (null) takes the name away again.
            'guild_name' => ['present', 'nullable', 'string', 'max:100'],
            // Same limits as the character images. No SVG: it can carry scripts. 5120 KB = 5 MB.
            'guild_emblem' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            // A missing file means "keep the emblem", so removing it needs its own flag.
            'remove_emblem' => ['sometimes', 'boolean'],
        ];
    }
}
