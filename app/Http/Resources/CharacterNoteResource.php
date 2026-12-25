<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CharacterNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->character_note_id,
            'title' => $this->title,
            'body' => $this->body,
            'color' => $this->color?->value,
            // Date only: the web app shows it as written, without time zone conversion.
            'entry_date' => $this->entry_date->toDateString(),
        ];
    }
}
