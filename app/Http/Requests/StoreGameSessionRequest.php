<?php

namespace App\Http\Requests;

use App\Models\Campaign;

class StoreGameSessionRequest extends GameSessionRequest
{
    
    // Authorization for the request
    public function authorize(): bool {

        // $campaign = $this->route('campaign');
        
        return true;
    }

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
