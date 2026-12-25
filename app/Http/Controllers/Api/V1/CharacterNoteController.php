<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CharacterNoteRequest;
use App\Http\Resources\CharacterNoteResource;
use App\Models\Character;
use App\Models\CharacterNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The diary on the character sheet. Private to the character's player: CharacterNoteRequest
 * checks that for writes, the Gate calls below for the actions without a request class.
 */
class CharacterNoteController extends Controller
{
    // Newest first. The ULID starts with a timestamp, so it orders entries of the same day.
    public function index(Character $character): AnonymousResourceCollection
    {
        Gate::authorize('manageNotes', $character);

        return CharacterNoteResource::collection(
            $character->notes()->orderByDesc('entry_date')->orderByDesc('character_note_id')->get()
        );
    }

    public function store(CharacterNoteRequest $request, Character $character): JsonResponse
    {
        // Through the relation, so character_id comes from the URL and never from the body.
        $note = $character->notes()->create($request->validated());

        return (new CharacterNoteResource($note))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(CharacterNoteRequest $request, Character $character, CharacterNote $note): CharacterNoteResource
    {
        $note->update($request->validated());

        return new CharacterNoteResource($note);
    }

    public function destroy(Character $character, CharacterNote $note): Response
    {
        Gate::authorize('manageNotes', $character);

        $note->delete();

        return response()->noContent();
    }
}
