<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\GameSession;
use App\Models\Location;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use App\Models\User;
use App\Services\Inventory\LogEffects;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The dev user's hand-made test data (Gor'thar and the first game session), so it comes back
 * after every migrate:fresh --seed instead of having to be typed in again.
 *
 * Runs after TestCampaignsSeeder, which creates the user and the campaign this belongs to.
 */
class DevCharacterSeeder extends Seeder
{
    public function run(): void
    {
        // Same guard as the other dev seeders: test data never leaves local.
        if (! app()->environment('local')) {
            $this->command->warn('DevCharacterSeeder skipped: APP_ENV is not "local".');

            return;
        }

        $dev = User::where('email', 'amiel.dev@gmail.com')->firstOrFail();
        $campaign = Campaign::where('campaign_name', 'Lord of the Seeds')->firstOrFail();

        // All or nothing: a failure half-way must not leave a session without its log, because
        // the "already there" checks below would then skip it on the next run.
        DB::transaction(function () use ($dev, $campaign): void {
            $this->seedCharacter($dev, $campaign);
            $this->seedSession($campaign);
        });
    }

    private function seedCharacter(User $dev, Campaign $campaign): void
    {
        // A player has one character per campaign. If it's already there, leave it alone:
        // a plain db:seed must not undo changes made in the app.
        if ($campaign->characters()->where('user_id', $dev->id)->exists()) {
            $this->command->info('Dev character already exists, left as it is.');

            return;
        }

        // Looked up by name, not id: the ids depend on the order the rules data was seeded in.
        $race = DndRace::where('ruleset', $campaign->ruleset)->where('race_name', 'Orc')->firstOrFail();
        $class = DndClass::where('ruleset', $campaign->ruleset)->where('class_name', 'Paladin')->firstOrFail();
        // By slug, not name: display names can be reworded in the rules CSVs ("Redemption" became
        // "Oath of Redemption"), but the slug is the key the seeders match on, so it stays the same.
        $subclass = DndSubclass::where('class_id', $class->class_id)
            ->where('slug', 'redemption')
            ->firstOrFail();

        // forceFill because the owner, campaign and image paths are not fillable (on purpose).
        // Level is left out: the column's default (1) is right.
        (new Character)->forceFill([
            'user_id' => $dev->id,
            'campaign_id' => $campaign->campaign_id,
            'character_name' => "Gor'thar Stronghunt",
            'race_id' => $race->race_id,
            'class_id' => $class->class_id,
            'subclass_id' => $subclass->subclass_id,
            'alignment' => 'Lawful Good',
            'character_biography' => 'Something Something',
            'strength' => 20,
            'dexterity' => 16,
            'constitution' => 15,
            'intelligence' => 13,
            'wisdom' => 16,
            'charisma' => 20,
            'saving_throw_proficiencies' => ['wis', 'cha'],
            'skill_proficiencies' => ['athletics', 'animal_handling', 'survival', 'intimidation', 'religion'],
            'skill_expertise' => ['athletics'],
            'saving_throw_expertise' => [],
            'character_image_path' => $this->imageIfPresent('characters/1/ptTojcPtprggLhMBpr0BDJOdKQKFa5xBymEwf2BA.jpg'),
            'profile_picture_path' => $this->imageIfPresent('characters/1/FWipOErlNcF7T5f8g7vC92z57xf3ofSGECtTGbCz.png'),
        ])->save();

        $this->command->info("Character Gor'thar Stronghunt seeded");
    }

    private function seedSession(Campaign $campaign): void
    {
        if ($campaign->gameSessions()->where('session_number', 1)->exists()) {
            $this->command->info('Session 1 already exists, left as it is.');

            return;
        }

        $session = new GameSession([
            'title' => 'Test Session',
            'session_number' => 1,
            'session_date' => '2026-12-21',
            'real_world_location' => 'Test Location',
        ]);
        $session->campaign()->associate($campaign);
        $session->save();

        $location = new Location(['name' => 'Test Location']);
        $location->campaign()->associate($campaign);
        $location->save();
        $session->locations()->attach($location);

        $events = [
            [
                'log_type' => 'exploration',
                'log_characters' => 'Party',
                'log_action' => 'arrived',
                'note' => 'party go brrrrrrrr',
                'details' => ['destination' => 'Waterdeep'],
                'logged_at' => '2026-12-21 16:09:32',
            ],
            [
                'log_type' => 'loot',
                'log_characters' => 'Dev User',
                'log_action' => 'looted',
                'details' => ['loot' => [['name' => 'Big black cockatoo', 'quantity' => 1]]],
                'logged_at' => '2026-12-21 16:10:28',
            ],
            [
                'log_type' => 'exploration',
                'log_characters' => "Gor'thar Stronghunt",
                'log_action' => 'arrived',
                'note' => 'fff',
                'details' => ['destination' => 'Waterdeep'],
                'logged_at' => '2026-12-21 18:19:51',
            ],
        ];

        $effects = new LogEffects($campaign);
        foreach ($events as $index => $event) {
            // Same steps as GameSessionEventController, so the loot is in the inventory too.
            $event['details'] = $effects->prepare($event['details'] ?? null);
            $line = $session->events()->make($event);
            // position isn't fillable (the server decides it), so set it separately.
            $line->forceFill(['position' => $index + 1])->save();
            $effects->apply($line);
        }

        $this->command->info('Session 1 seeded with '.count($events).' log lines');
    }

    /**
     * The uploaded pictures are not in git (storage/ is ignored), but migrate:fresh doesn't
     * delete them either. So: use the picture when it's on this machine, otherwise none,
     * rather than saving a path to a missing file.
     */
    private function imageIfPresent(string $path): ?string
    {
        return Storage::disk('public')->exists($path) ? $path : null;
    }
}
