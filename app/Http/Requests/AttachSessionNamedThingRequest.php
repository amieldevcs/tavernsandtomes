<?php

namespace App\Http\Requests;

use App\Models\GameSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /game-sessions/{game_session}/npcs
 * POST /game-sessions/{game_session}/locations
 *
 * Both endpoints take "a name (+ optional note)", so they share one request class.
 * We attach BY NAME so the person logging can just type "Elminster" without first
 * having to look up or create the NPC somewhere else.
 */
class AttachSessionNamedThingRequest extends FormRequest
{
    public function session(): GameSession
    {
        return $this->route('game_session');
    }

    public function authorize(): bool
    {
        return $this->user()?->can('manageSessions', $this->session()->campaign) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'], // stored on the pivot (this session only)
            'type' => ['nullable', 'string', 'max:50'],    // locations only: city, dungeon, tavern...
        ];
    }

    // Trimmed name, so " Elminster " and "Elminster" are the same NPC.
    public function name(): string
    {
        return trim((string) $this->validated('name'));
    }
}
