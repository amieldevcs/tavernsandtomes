<?php

namespace App\Http\Requests;

use App\Models\GameSession;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT /game-sessions/{game_session}/events/order
 * Body: {"ids": ["01J...", "01J...", ...]}  every line of the session, in the new order.
 *
 * Sending the FULL list (instead of "move X after Y") keeps the server simple and makes the
 * request idempotent: sending it twice gives the same result.
 */
class ReorderGameSessionEventsRequest extends FormRequest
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
            // "present" + "array" lets an empty session send [] without a 422.
            'ids' => ['present', 'array', 'max:5000'],
            // distinct: the same line twice is a broken client, reject it.
            'ids.*' => ['string', 'distinct'],
        ];
    }
}
