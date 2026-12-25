<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GameSessionEventRequest;
use App\Http\Requests\ReorderGameSessionEventsRequest;
use App\Http\Resources\GameSessionEventResource;
use App\Models\GameSession;
use App\Models\GameSessionEvent;
use App\Services\Inventory\Inventory;
use App\Services\Inventory\LogEffects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The session log: one row per thing that happened at the table.
 *
 * Reading is open to every campaign member; writing goes through the FormRequests,
 * whose authorize() asks CampaignPolicy::manageSessions (admin, story writer or DM).
 */
class GameSessionEventController extends Controller
{
    /**
     * GET /game-sessions/{game_session}/events
     *
     * No pagination on purpose: a session has at most a few hundred lines, and the UI
     * needs all of them at once to drag-and-drop and to compute combat state.
     */
    public function index(GameSession $gameSession): AnonymousResourceCollection
    {
        Gate::authorize('view', $gameSession->campaign);

        // events() is already ordered by position.
        return GameSessionEventResource::collection($gameSession->events()->get());
    }

    /**
     * POST /game-sessions/{game_session}/events
     * Appends a line at the end (position = last + 1).
     */
    public function store(GameSessionEventRequest $request, GameSession $gameSession): JsonResponse
    {
        $event = DB::transaction(function () use ($request, $gameSession): GameSessionEvent {
            // Lock the SESSION row so two people logging at the same moment can't both
            // read the same max(position) and end up with duplicate positions.
            GameSession::query()->whereKey($gameSession->getKey())->lockForUpdate()->firstOrFail();

            $effects = $this->effects($gameSession);
            $data = $request->eventData();
            $data['details'] = $effects->prepare($data['details'] ?? null);
            $event = $gameSession->events()->make($data);
            $event->position = (int) $gameSession->events()->max('position') + 1;
            // If the client didn't say when it happened, it happened now.
            $event->logged_at ??= now();
            $event->save();
            // Loot goes into the inventory, gold into the ledger. If that's impossible (nobody has
            // the potion that was drunk), the transaction takes the line back too.
            $effects->apply($event);

            return $event;
        });

        return (new GameSessionEventResource($event))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * PATCH /game-sessions/{game_session}/events/{event}
     *
     * Partial edit. "details" is replaced as a whole when sent (no deep merge), so
     * removing a key in the UI really removes it.
     * scopeBindings() on the route guarantees $event belongs to $gameSession.
     */
    public function update(GameSessionEventRequest $request, GameSession $gameSession, GameSessionEvent $event): GameSessionEventResource
    {
        // validated() is a METHOD. The old code used ->validated (a property), which is null.
        DB::transaction(function () use ($request, $gameSession, $event): void {
            $effects = $this->effects($gameSession);
            $data = $request->eventData();
            if (isset($data['details'])) {
                $data['details'] = $effects->prepare($data['details']);
            }
            // Saves it, and corrects the inventory and the ledger where the line changed.
            $effects->update($event->fill($data));
        });

        return new GameSessionEventResource($event->refresh());
    }

    /**
     * DELETE /game-sessions/{game_session}/events/{event}
     *
     * We leave a gap in the positions (1, 2, 4). That's fine: positions only need to
     * SORT correctly, they don't need to be consecutive.
     */
    public function destroy(GameSession $gameSession, GameSessionEvent $event): Response
    {
        // Locked once the session is done (admins excepted), see CampaignPolicy::editSession.
        Gate::authorize('editSession', [$gameSession->campaign, $gameSession]);

        DB::transaction(function () use ($gameSession, $event): void {
            $this->effects($gameSession)->revert($event);
            $event->delete();
        });

        return response()->noContent();
    }

    /**
     * PUT /game-sessions/{game_session}/events/order   body: {"ids": [...]}
     *
     * The list must be EXACTLY the session's lines (same ids, none missing, none extra).
     * Anything else means the client's copy is stale (someone added/deleted a line in the
     * meantime), so we answer 422 and the client reloads instead of us guessing.
     */
    public function reorder(ReorderGameSessionEventsRequest $request, GameSession $gameSession): AnonymousResourceCollection
    {
        /** @var list<string> $ids */
        $ids = $request->validated('ids');

        DB::transaction(function () use ($ids, $gameSession): void {
            GameSession::query()->whereKey($gameSession->getKey())->lockForUpdate()->firstOrFail();

            $existing = $gameSession->events()->pluck('game_session_event_id')->all();

            // Same size + no difference = same set (ids were already checked as distinct).
            if (count($ids) !== count($existing) || array_diff($existing, $ids) !== []) {
                throw ValidationException::withMessages([
                    'ids' => 'The log changed while you were reordering it. Reload and try again.',
                ]);
            }

            // One UPDATE per line. Fine for a few hundred lines and much easier to read
            // than a giant CASE statement.
            foreach ($ids as $index => $id) {
                GameSessionEvent::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        });

        return GameSessionEventResource::collection($gameSession->events()->get());
    }

    // Call it inside the transaction: it also makes other inventory changes wait.
    private function effects(GameSession $gameSession): LogEffects
    {
        (new Inventory)->lock($gameSession->campaign);

        return new LogEffects($gameSession->campaign);
    }
}
