<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GameSessionEvent;
use App\Http\Requests\GameSessionEventRequest;
use App\Http\Requests\UpdateGameSessionEventRequest;
use App\Http\Resources\GameSessionEventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Models\GameSession;
use Illuminate\Http\Request;

class GameSessionEventController extends Controller
{
    public function index(GameSession $gameSession): AnonymousResourceCollection {
 
        return GameSessionEventResource::collection(
            $gameSession->event_log()->orderBy('game_session_event_id')->cursorPaginate(50)
        );
    }

    public function show(GameSessionEvent $event) {
         
    }

    // POST: /game-sessions/{game-session-id}/game-session-events
    // {
    //     "action": "Roll Initiative",
    //     "log_type": "combat"
    // }    
    public function store(GameSessionEventRequest $request, GameSession $gameSession): JsonResponse 
    {

        $event = $gameSession->event_log()->make($request->validated());
        $event->log_type = "combat";
        $event->save();

        return (new GameSessionEventResource($event->refresh()))
            ->response()
            ->setStatusCode(201);
        
    }

    /**
     * Patch: /game-sessions/{session_id}/game-session-event
     * 
     * @param UpdateGameSessionEventRequest $request
     * @param GameSession $gameSession
     * @param GameSessionEvent $gameSessionEvent
     * @return GameSessionEventResource
     */
    public function update(UpdateGameSessionEventRequest $request, GameSession $gameSession, GameSessionEvent $gameSessionEvent): GameSessionEventResource {
    
        $gameSessionEvent->fill($request->validated)->save();

        return new GameSessionEventResource($gameSessionEvent->refresh());
    }

    public function destroy() {

    }


}
