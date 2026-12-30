<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SessionStatus;
use Illuminate\Database\Eloquent\Builder;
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
     * The characters who were at the table. Chosen in the New Session form.
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'session_participants', 'session_id', 'character_id')
            ->withPivot('user_id')
            ->withTimestamps()
            ->orderBy('character_name');
    }

    /**
     * Replaces who was present. The table also wants the player (user_id) of each character, so we
     * look that up here instead of trusting the client with it.
     *
     * @param  list<int>  $characterIds  already checked to be in this campaign
     */
    public function setParticipants(array $characterIds): void
    {
        $this->participants()->sync(
            Character::whereKey($characterIds)->pluck('user_id', 'id')
                ->map(fn (int $userId): array => ['user_id' => $userId])->all()
        );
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

    // Party money that changed hands this session. Characters have their own purse, so their
    // entries don't count.
    public function partyLedger(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'session_id', 'session_id')->whereNull('character_id');
    }

    /**
     * Copper carried in from before this session. The index endpoint fills this for every session
     * in one go (see GameSessionController::index); when it's null we ask the database.
     */
    public ?int $copperBefore = null;

    // This session's own change of the party's money, in copper.
    public function sessionCopper(): int
    {
        // Loaded: add up in PHP, so a list of sessions doesn't cost one query each.
        return (int) ($this->relationLoaded('partyLedger') ? $this->partyLedger : $this->partyLedger())->sum('amount_cp');
    }

    /**
     * The party's money at the end of this session, in copper.
     *
     * Nothing is stored: it's the sum of the ledger up to here. That's what makes a new session
     * "start" with the previous one's money, and changing an old entry fixes every later total.
     */
    public function partyCopper(): int
    {
        return $this->copperBefore() + $this->sessionCopper();
    }

    public function copperBefore(): int
    {
        return $this->copperBefore ??= (int) $this->entriesBefore()->sum('amount_cp');
    }

    // partyCopper() in coins. Reads every entry up to here, so only for one session at a time.
    /** @return array<string, int> */
    public function partyCoins(): array
    {
        return Campaign::coinsOf($this->entriesBefore()->get('ledger_entries.*')->concat($this->partyLedger()->get()));
    }

    /** @return Builder<LedgerEntry> */
    private function entriesBefore(): Builder
    {
        return LedgerEntry::query()
            ->leftJoin('game_sessions', 'game_sessions.session_id', '=', 'ledger_entries.session_id')
            ->where('ledger_entries.campaign_id', $this->campaign_id)
            ->whereNull('character_id')
            // Money that changed outside a session has no place in the order of sessions, so it
            // counts from the start. The latest session then always shows what the party has now.
            ->where(fn ($q) => $q->whereNull('ledger_entries.session_id')
                ->orWhere('game_sessions.session_number', '<', $this->session_number));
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
