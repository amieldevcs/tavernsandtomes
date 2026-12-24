<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CharacterPicturesRequest;
use App\Http\Requests\StoreCharacterRequest;
use App\Http\Requests\UpdateCharacterRequest;
use App\Http\Resources\CharacterResource;
use App\Http\Resources\CharacterSheetResource;
use App\Models\Campaign;
use App\Models\Character;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Characters inside a campaign. Created by the step form (store), read by
 * the character sheet (show) and changed from it (update).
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

    // GET /characters/{character} - the full sheet. Any member of the campaign may read it.
    public function show(Character $character): CharacterSheetResource
    {
        Gate::authorize('view', $character);

        return $this->sheet($character);
    }

    // PATCH /characters/{character} - change part of the sheet; only the fields sent are touched.
    // Answers with the whole sheet, because one change moves others: a new race brings other
    // traits and speed, a new level brings more features and a higher proficiency bonus.
    //
    // TODO (future): milestones. A "Milestone" button per character will push what happened in
    // the story into character_biography. Nothing writes to the biography from here until then.
    public function update(UpdateCharacterRequest $request, Character $character): CharacterSheetResource
    {
        // One transaction: the total level and the extra classes only make sense together.
        DB::transaction(function () use ($request, $character): void {
            $character->update($request->safe()->except(['multiclasses', 'tool_choices']));

            // The request carries the complete list, so replacing it covers adding, removing and
            // levelling in one go. Nothing else points at these rows, so new ids don't matter.
            if ($request->has('multiclasses')) {
                $character->multiclasses()->delete();
                $character->multiclasses()->createMany($request->validated('multiclasses'));
            }

            // Each grant sent has its complete list of picks; grants not sent keep theirs.
            foreach ($request->validated('tool_choices', []) as $choice) {
                $character->toolChoices()->where('tool_grant_id', $choice['grant_id'])->delete();
                $character->toolChoices()->createMany(array_map(
                    fn (int $itemId) => ['tool_grant_id' => $choice['grant_id'], 'item_id' => $itemId],
                    $choice['item_ids'],
                ));
            }
        });

        return $this->sheet($character);
    }

    // POST /characters/{character}/pictures (multipart/form-data) - replace one or both pictures.
    public function updatePictures(CharacterPicturesRequest $request, Character $character): CharacterSheetResource
    {
        $stored = [];
        $replaced = [];

        try {
            foreach (['character_image', 'profile_picture'] as $field) {
                $path = $this->storeImage($request->file($field), $character, $stored);
                if ($path !== null) {
                    $replaced[] = $character->{"{$field}_path"};
                    $character->{"{$field}_path"} = $path;
                }
            }
            $character->save();
        } catch (Throwable $e) {
            Storage::disk('public')->delete($stored);
            throw $e;
        }

        // Only now that the row points at the new files are the old ones really unused.
        // array_filter: there is no old file when the character had no picture yet.
        Storage::disk('public')->delete(array_filter($replaced));

        return $this->sheet($character);
    }

    private function sheet(Character $character): CharacterSheetResource
    {
        // Load everything the sheet reads up front, so Character::raceTraits() and friends
        // don't trigger one query per relation. Ordered by id = the rules book's order.
        $character->load([
            'race.features' => fn ($q) => $q->orderBy('race_feature_id'),
            'race.parent.features' => fn ($q) => $q->orderBy('race_feature_id'),
            'dndClass.features' => fn ($q) => $q->orderBy('class_feature_id'),
            'subclass.features' => fn ($q) => $q->orderBy('subclass_feature_id'),
            'multiclasses.dndClass.features' => fn ($q) => $q->orderBy('class_feature_id'),
            'multiclasses.subclass.features' => fn ($q) => $q->orderBy('subclass_feature_id'),
            'race.toolGrants',
            'race.parent.toolGrants',
            'dndClass.toolGrants',
            'multiclasses.dndClass.toolGrants',
            'toolChoices',
            'race.equipmentGrants',
            'race.parent.equipmentGrants',
            'dndClass.equipmentGrants',
            'subclass.equipmentGrants',
            'multiclasses.dndClass.equipmentGrants',
            'multiclasses.subclass.equipmentGrants',
        ]);

        return new CharacterSheetResource($character);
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
