<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

// POST /characters/{character}/pictures: a new character image, a new profile picture, or both.
class CharacterPicturesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('character'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Same limits as at creation (StoreCharacterRequest). required_without: an empty request
        // would otherwise "succeed" without changing anything.
        $image = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

        return [
            'character_image' => ['required_without:profile_picture', ...$image],
            'profile_picture' => ['required_without:character_image', ...$image],
        ];
    }
}
