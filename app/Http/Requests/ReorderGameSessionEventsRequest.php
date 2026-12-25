<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\GameSession;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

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
            // "present" + "array" lets an empty session send [] without a 422.
            'ids' => ['present', 'array', 'max:5000'],
            // distinct: the same line twice is a broken client, reject it.
            'ids.*' => ['string', 'distinct'],
        ];
    }
}
