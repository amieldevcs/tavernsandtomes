<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GameSessionEvent;
use App\Http\Requests\GameSessionEventRequest;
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

    public function store(GameSessionEventRequest $request, GameSession $gameSession): JsonResponse {

        $data = $request->validated();

        DB::transaction(
            
        )

        
    }

    public function update() {

    }

    public function destroy() {

    }


}
