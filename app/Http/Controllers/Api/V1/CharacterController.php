<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCharacterRequest;
use App\Http\Resources\CharacterResource;
use App\Models\Campaign;
use App\Models\Character;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Characters inside a campaign. Only "create" for now (the step form);
 * viewing/editing a sheet comes with the character page.
 */
class CharacterController extends Controller
{
    // POST /campaigns/{campaign}/characters   (multipart/form-data)
    public function store(StoreCharacterRequest $request, Campaign $campaign): JsonResponse
    {
        // Files we've written so far, so we can delete them if anything fails afterwards.
        $stored = [];

        try {
            $character = DB::transaction(function () use ($request, $campaign, &$stored): Character {
                // The files are not columns: fill everything else, then store them separately.
                $character = new Character($request->safe()->except(['character_image', 'profile_picture']));

                // Ownership comes from the session and the URL, never from the body.
                $character->user_id = $request->user()->id;
                $character->campaign_id = $campaign->campaign_id;
                $character->save(); // first save gives us the id for the folder name

                // characters/{id}/... keeps one character's files together (easy to clean up).
                // store() picks a random file name, so users can't overwrite each other's files.
                $character->character_image_path = $this->storeImage($request->file('character_image'), $character, $stored);
                $character->profile_picture_path = $this->storeImage($request->file('profile_picture'), $character, $stored);
                $character->save();

                return $character;
            });
        } catch (Throwable $e) {
            // The transaction rolled the row back; remove files that no row points to anymore.
            Storage::disk('public')->delete($stored);
            throw $e;
        }

        return (new CharacterResource($character))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /** @param array<int, string> $stored */
    private function storeImage(?UploadedFile $file, Character $character, array &$stored): ?string
    {
        if ($file === null) {
            return null;
        }

        $path = $file->store("characters/{$character->id}", 'public');
        $stored[] = $path;

        return $path;
    }
}
