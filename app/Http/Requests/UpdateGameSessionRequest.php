<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Campaign;
use App\Models\GameSession;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

final class UpdateGameSessionRequest extends GameSessionRequest
{
    // Route: PUT|PATCH /sessions/{game_session}. The URL only contains the
    // session, so we reach the campaign through it.
    protected function campaign(): Campaign
    {
        return $this->session()->campaign;
    }

    protected function ignoredSessionId(): ?string
    {
        return (string) $this->session()->getKey();
    }

    public function session(): GameSession
    {
        return $this->route('game_session');
    }

    // Editing an EXISTING session also respects the lock: once it is "done", only a
    // campaign admin can change its details. (Creating uses the parent's manageSessions.)
    public function authorize(): Response
    {
        return Gate::inspect('editSession', [$this->campaign(), $this->session()]);
    }
}
