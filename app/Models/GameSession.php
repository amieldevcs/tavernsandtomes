<?php

namespace App\Models;

use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameSession extends Model
{
    use HasUlids;

    protected $primaryKey = 'session_id';

    protected $fillable = [
        'title',
        'session_number',
        'session_date',
        'real_world_location',
        'notes',
        'session_summary',
        'ai_summary',
    ];

    // status is NOT fillable: it only changes through the Finish Session endpoint, never
    // through a normal create/update form. The default here mirrors the column default, so a
    // freshly created model already says "in_progress" before it is reloaded from the database.
    protected $attributes = [
        'status' => 'in_progress',
    ];

    // Add casts to make sure data follows the correct data type
    protected function casts(): array
    {
        return [
            'session_number' => 'integer',
            'session_date' => 'date',
            'status' => SessionStatus::class,
        ];
    }

    // Finished with "Finish Session": locked for everyone except campaign admins.
    public function isDone(): bool
    {
        return $this->status === SessionStatus::Done;
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    /**
     * The session log, always in display order.
     *
     * Named "events" (not eventLog) because route scopeBindings() looks for a relation
     * named after the plural of the {event} URL parameter. That is what makes
     * /game-sessions/A/events/{id-of-a-line-in-B} a 404 instead of editing another session.
     */
    public function events(): HasMany
    {
        return $this->hasMany(GameSessionEvent::class, 'session_id', 'session_id')
            ->orderBy('position');
    }

    /**
     * NPCs the party met this session. The NPC itself belongs to the campaign, so the same
     * NPC can show up in many sessions; the pivot can hold a per-session note.
     */
    public function npcs(): BelongsToMany
    {
        return $this->belongsToMany(Npc::class, 'session_npcs', 'session_id', 'npc_id')
            ->withPivot('notes')
            ->withTimestamps()
            ->orderBy('name');
    }

    /**
     * In-game (Forgotten Realms) places visited this session. Same idea as npcs().
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'session_locations', 'session_id', 'location_id')
            ->withPivot('notes')
            ->withTimestamps()
            ->orderBy('name');
    }

    /**
     * Gold carried in from earlier sessions. The index endpoint fills this for every session
     * in one go (see GameSessionController::index); when it's null we ask the database.
     */
    public ?int $goldBefore = null;

    /**
     * This session's own gold change: the sum of its log lines' details.gold_delta.
     *
     * If the events are already loaded (show page) we add them up in PHP, so we don't
     * hit the database twice. Otherwise we let PostgreSQL do the sum in one query.
     */
    public function sessionGold(): int
    {
        if ($this->relationLoaded('events')) {
            return (int) $this->events->sum(
                fn (GameSessionEvent $event): int => (int) ($event->details['gold_delta'] ?? 0)
            );
        }

        return (int) $this->events()
            ->reorder() // ORDER BY is pointless (and not allowed with SUM in Postgres) here
            ->selectRaw("COALESCE(SUM((details->>'gold_delta')::integer), 0) AS total")
            ->value('total');
    }

    /**
     * Party gold at the end of this session.
     *
     * Nothing is stored: gold is never a column, only gold_delta values on log lines. So the
     * party's gold = every gold_delta of the EARLIER sessions of the campaign + this one's.
     * That's what makes a new session "start" with the previous session's ending gold, and
     * editing an old line automatically fixes every later total.
     */
    public function partyGold(): int
    {
        return $this->goldBefore() + $this->sessionGold();
    }

    public function goldBefore(): int
    {
        if ($this->goldBefore !== null) {
            return $this->goldBefore;
        }

        // details->>'gold_delta' reads the JSON key as text; ::integer turns it into a number.
        // COALESCE turns "no lines at all" (SUM = NULL) into 0.
        return $this->goldBefore = (int) GameSessionEvent::query()
            ->join('game_sessions', 'game_sessions.session_id', '=', 'game_session_events.session_id')
            ->where('game_sessions.campaign_id', $this->campaign_id)
            ->where('game_sessions.session_number', '<', $this->session_number)
            ->selectRaw("COALESCE(SUM((details->>'gold_delta')::integer), 0) AS total")
            ->value('total');
    }

    /**
     * Every looted item of the session, added up by name.
     *
     * "Potion of Healing" and "potion of healing" are the same item, so we group on the
     * lower-cased name but keep the first spelling we saw for display.
     *
     * @return list<array{name: string, quantity: int}>
     */
    public function lootTotals(): array
    {
        $totals = [];

        foreach ($this->events as $event) {
            foreach ($event->details['loot'] ?? [] as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $key = mb_strtolower($name);
                $totals[$key] ??= ['name' => $name, 'quantity' => 0];
                // A loot line without a quantity means "one of them".
                $totals[$key]['quantity'] += (int) ($item['quantity'] ?? 1);
            }
        }

        return array_values($totals);
    }
}
