<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Campaign;

class StoreGameSessionRequest extends GameSessionRequest
{
    // authorize() is inherited from GameSessionRequest (manageSessions).

    // Route: POST /campaigns/{campaign}/game-sessions. Laravel has already
    // turned {campaign} into a Campaign model (route model binding).
    protected function campaign(): Campaign
    {
        return $this->route('campaign');
    }

    protected function ignoredSessionId(): ?string
    {
        return null; // nothing to ignore when creating
    }
}
