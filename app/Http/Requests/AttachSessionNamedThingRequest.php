<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\GameSession;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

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

    public function authorize(): Response
    {
        // editSession = manageSessions, plus: a finished ("done") session is locked for
        // everyone but campaign admins. inspect() keeps the policy's 403 message.
        return Gate::inspect('editSession', [$this->session()->campaign, $this->session()]);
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
