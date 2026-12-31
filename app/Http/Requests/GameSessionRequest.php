<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Rules shared by "create" and "update". The two subclasses only differ in
 * HOW they find the campaign and which session (if any) to ignore.
 */
abstract class GameSessionRequest extends FormRequest
{
    // The campaign this request is about.
    abstract protected function campaign(): Campaign;

    // The session being edited (null when creating), so the unique rule can skip it.
    abstract protected function ignoredSessionId(): ?string;

    // Runs BEFORE validation, so outsiders get a 403 and never learn
    // anything from validation messages.
    // bool|Response: UpdateGameSessionRequest overrides this with the session lock check,
    // which returns a Response (so its 403 carries a message).
    public function authorize(): bool|Response
    {
        // Admins, story writers and the DM (CampaignPolicy::manageSessions).
        return $this->user()?->can('manageSessions', $this->campaign()) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // PUT replaces everything, so the date is required. PATCH sends
        // only what changed, so it's "sometimes".
        $presence = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'session_number' => [
                'sometimes',
                'integer',
                'min:1',
                'max:32767', // the column is a smallInteger
                // Unique, but only within THIS campaign, and ignoring the
                // session currently being edited.
                Rule::unique('game_sessions', 'session_number')
                    ->where('campaign_id', $this->campaign()->getKey())
                    ->ignore($this->ignoredSessionId(), 'session_id'),
            ],
            'title' => ['sometimes', 'string', 'max:150'],
            'session_date' => [$presence, 'date'],
            'real_world_location' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string'],
            'session_summary' => ['nullable', 'string'],
            'ai_summary' => ['nullable', 'string'],
            // Characters present. Only characters of THIS campaign, so nobody can attach (or find
            // out about) a character of another table.
            'participants' => ['sometimes', 'array', 'max:50'],
            'participants.*' => ['integer', 'distinct', Rule::exists('characters', 'id')->where('campaign_id', $this->campaign()->getKey())],
        ];
    }

    /**
     * The columns of the session itself. Participants live in their own table, see
     * GameSession::setParticipants().
     *
     * @return array<string, mixed>
     */
    public function sessionData(): array
    {
        return Arr::except($this->validated(), 'participants');
    }
}
