<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\Coin;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\GameSession;
use App\Models\LedgerEntry;
use App\Services\Inventory\Coins;
use App\Services\Inventory\Inventory;
use App\Services\Inventory\Purse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The money of the party and its characters, and where it went. Every member reads. Admin, story
 * writer and DM change everything; a player only what's in their own character's purse.
 *
 * Entries that come from a session log line are changed by editing that line, never here.
 */
class LedgerController extends Controller
{
    public function __construct(private readonly Purse $purse, private readonly Inventory $inventory) {}

    // GET /campaigns/{campaign}/ledger - newest first.
    public function index(Campaign $campaign): JsonResponse
    {
        Gate::authorize('view', $campaign);

        return response()->json(['data' => $campaign->ledger()
            ->with('session:session_id,session_number,title', 'character:id,character_name', 'creator:id,name')
            // The id is a ULID, which sorts by creation time: the order within one day.
            ->orderByDesc('entry_date')->orderByDesc('ledger_entry_id')
            ->get()->map(fn (LedgerEntry $e) => [
                'id' => $e->ledger_entry_id,
                'date' => $e->entry_date->toDateString(),
                'session_id' => $e->session_id,
                'session_number' => $e->session?->session_number,
                'character_id' => $e->character_id, // null = the party
                'character_name' => $e->character?->character_name,
                'type' => $e->type,
                'amount_cp' => $e->amount_cp,
                'coins' => Coins::all($e->coins()), // + in, - out; both when a coin was broken for change
                'items' => $e->items,
                'description' => $e->description,
                'created_by' => $e->creator?->name,
                'from_log' => $e->event_id !== null,
            ])]);
    }

    // POST /campaigns/{campaign}/ledger   amount_cp: + gained, - spent
    public function store(Request $request, Campaign $campaign): Response
    {
        $data = $request->validate([
            'character_id' => ['nullable', 'integer'],
            'amount_cp' => ['required', 'integer', Rule::notIn([0]), 'between:-100000000000,100000000000'],
            'coin' => ['nullable', Rule::enum(Coin::class)], // the one it was typed in; none = gold
            'items' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'session_id' => ['nullable', 'string'],
            'entry_date' => ['sometimes', 'date'],
        ]);
        $owner = $this->purseIn($campaign, $data['character_id'] ?? null);
        $session = self::sessionFor($campaign, $data['session_id'] ?? null);

        DB::transaction(function () use ($campaign, $owner, $data, $session): void {
            $this->inventory->lock($campaign);
            $this->purse->change($owner, $data['amount_cp'], [
                'items' => $data['items'] ?? null,
                'description' => $data['description'] ?? null,
                'session_id' => $session?->session_id,
                'entry_date' => $data['entry_date'] ?? $session?->session_date->toDateString() ?? now()->toDateString(),
            ], Coin::from($data['coin'] ?? 'gp'));
            if ($data['amount_cp'] < 0) {
                $this->purse->mustCover($owner, 'amount_cp');
            }
        });

        return response()->noContent();
    }

    // POST /campaigns/{campaign}/ledger/transfer - null = the party.
    public function transfer(Request $request, Campaign $campaign): Response
    {
        $data = $request->validate([
            'from_character_id' => ['nullable', 'integer'],
            'to_character_id' => ['nullable', 'integer', 'different:from_character_id'],
            'amount_cp' => ['required', 'integer', 'between:1,100000000000'],
            'coin' => ['nullable', Rule::enum(Coin::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'session_id' => ['nullable', 'string'],
        ]);
        if (($data['from_character_id'] ?? null) === ($data['to_character_id'] ?? null)) {
            throw ValidationException::withMessages(['to_character_id' => 'Choose two different purses.']);
        }

        // Giving money away needs rights to the giver's purse only: a player may pay the party.
        $from = $this->purseIn($campaign, $data['from_character_id'] ?? null);
        $to = $this->characterIn($campaign, $data['to_character_id'] ?? null) ?? $campaign;
        $session = self::sessionFor($campaign, $data['session_id'] ?? null);

        DB::transaction(function () use ($campaign, $from, $to, $data, $session): void {
            $this->inventory->lock($campaign);
            $this->purse->transfer($from, $to, $data['amount_cp'], [
                'description' => $data['description'] ?? null, 'session_id' => $session?->session_id,
            ], Coin::from($data['coin'] ?? 'gp'));
        });

        return response()->noContent();
    }

    // POST /campaigns/{campaign}/ledger/exchange - at a money changer: `count` coins of one kind for
    // the same worth in another. The only way to get bigger coins out of smaller ones.
    public function exchange(Request $request, Campaign $campaign): Response
    {
        $data = $request->validate([
            'character_id' => ['nullable', 'integer'],
            'from' => ['required', Rule::enum(Coin::class)],
            'to' => ['required', Rule::enum(Coin::class), 'different:from'],
            'count' => ['required', 'integer', 'between:1,1000000000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'session_id' => ['nullable', 'string'],
        ]);
        $owner = $this->purseIn($campaign, $data['character_id'] ?? null);
        $session = self::sessionFor($campaign, $data['session_id'] ?? null);

        DB::transaction(function () use ($campaign, $owner, $data, $session): void {
            $this->inventory->lock($campaign);
            $this->purse->exchange($owner, Coin::from($data['from']), Coin::from($data['to']), $data['count'], [
                'description' => $data['description'] ?? null,
                'session_id' => $session?->session_id,
                'entry_date' => $session?->session_date->toDateString() ?? now()->toDateString(),
            ]);
        });

        return response()->noContent();
    }

    // DELETE /campaigns/{campaign}/ledger/{entry} - a mistake; the money goes back.
    public function destroy(Campaign $campaign, string $entry): Response
    {
        $found = $campaign->ledger()->findOrFail($entry);
        Gate::authorize('manageInventory', $campaign);
        if ($found->event_id) {
            throw ValidationException::withMessages(['entry' => 'This comes from the session log. Change or delete that log line instead.']);
        }
        self::sessionFor($campaign, $found->session_id); // refuses when that session is locked

        DB::transaction(function () use ($campaign, $found): void {
            $this->inventory->lock($campaign);
            $entries = $found->transfer_id
                ? $campaign->ledger()->where('transfer_id', $found->transfer_id)->get()
                : collect([$found]);
            foreach ($entries as $e) {
                $owner = $e->character ?? $campaign;
                $this->purse->undo($e);
                if ($e->amount_cp > 0) {
                    $this->purse->mustCover($owner, 'entry');
                }
            }
        });

        return response()->noContent();
    }

    // The session an entry belongs to. A finished one is locked for everyone but admins, and that
    // includes its money (see CampaignPolicy::editSession).
    public static function sessionFor(Campaign $campaign, ?string $id): ?GameSession
    {
        if ($id === null) {
            return null;
        }
        $session = $campaign->gameSessions()->find($id)
            ?? throw ValidationException::withMessages(['session_id' => 'That session is not in this campaign.']);
        abort_if($session->isDone() && ! $campaign->isAdmin(request()->user()), Response::HTTP_FORBIDDEN,
            'This session is finished. Only a campaign admin can change it.');

        return $session;
    }

    private function purseIn(Campaign $campaign, ?int $characterId): Campaign|Character
    {
        $character = $this->characterIn($campaign, $characterId);
        $character ? Gate::authorize('manageItems', $character) : Gate::authorize('manageInventory', $campaign);

        return $character ?? $campaign;
    }

    private function characterIn(Campaign $campaign, ?int $id): ?Character
    {
        return $id === null ? null : ($campaign->characters()->find($id)
            ?? throw ValidationException::withMessages(['character_id' => 'That character is not in this campaign.']));
    }
}
