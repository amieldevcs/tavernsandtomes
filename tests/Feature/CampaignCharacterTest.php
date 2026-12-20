<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// The campaign payload tells each user whether THEY have a character in it,
// which drives the "create your character" panel in the web app.
class CampaignCharacterTest extends TestCase
{
    use RefreshDatabase;

    // Rules rows the characters point at (campaigns default to the 2014 ruleset).
    private DndRace $race;
    private DndClass $ranger;
    private DndSubclass $hunter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->race = DndRace::factory()->create(['race_name' => 'Elf (Wood)', 'slug' => 'elf-wood']);
        $this->ranger = DndClass::factory()->create(['class_name' => 'Ranger', 'slug' => 'ranger']);
        $this->hunter = DndSubclass::factory()->for($this->ranger, 'dndClass')
            ->create(['subclass_name' => 'Hunter', 'slug' => 'hunter']);
    }

    private function campaignFor(User $admin): string
    {
        Sanctum::actingAs($admin);

        return $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'A test campaign.'])
            ->assertCreated()
            ->json('data.campaign_id');
    }

    private function characterFor(User $user, ?string $campaignId): Character
    {
        // forceCreate: user_id/campaign_id are not mass-assignable (the API sets them).
        return Character::forceCreate([
            'character_name' => "Gor'thar",
            'user_id' => $user->id,
            'campaign_id' => $campaignId,
            'race_id' => $this->race->race_id,
            'alignment' => 'Chaotic Good',
            'character_biography' => 'Raised by wolves.',
            'class_id' => $this->ranger->class_id,
        ]);
    }

    public function test_my_character_id_is_null_without_a_character(): void
    {
        $this->campaignFor(User::factory()->create());

        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character_id', null);
    }

    public function test_my_character_id_is_the_users_character_in_that_campaign(): void
    {
        $user = User::factory()->create();
        $id = $this->campaignFor($user);
        $character = $this->characterFor($user, $id);

        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character_id', $character->id);
    }

    // The sidebar and top bar show the character's name and picture instead of the account's.
    public function test_campaign_carries_my_character_name_and_profile_picture(): void
    {
        $user = User::factory()->create();
        $id = $this->campaignFor($user);

        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character', null);

        $character = $this->characterFor($user, $id);
        $character->forceFill(['profile_picture_path' => 'characters/elowen.png'])->save();

        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character.id', $character->id)
            ->assertJsonPath('data.my_character.character_name', "Gor'thar")
            ->assertJsonPath('data.my_character.profile_picture_url', Storage::disk('public')->url('characters/elowen.png'));
    }

    public function test_other_players_or_other_campaigns_characters_do_not_count(): void
    {
        $admin = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        // The player has a character here, the admin only has an unassigned one.
        $this->characterFor($player, $id);
        $this->characterFor($admin, null);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character_id', null);
    }

    // The party list badges members who still have to make their character, so the members
    // endpoint says, per member, whether they have one in THIS campaign.
    public function test_members_list_reports_who_has_a_character(): void
    {
        $admin = User::factory()->create(['name' => 'Aria']);
        $player = User::factory()->create(['name' => 'Bram']);
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        // Bram has a character here; Aria only has one outside any campaign (doesn't count).
        $this->characterFor($player, $id);
        $this->characterFor($admin, null);

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/campaigns/{$id}/members")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Aria')
            ->assertJsonPath('data.0.has_character', false)
            ->assertJsonPath('data.1.name', 'Bram')
            ->assertJsonPath('data.1.has_character', true);
    }

    // The session page shows characters instead of accounts, so each member carries a small
    // summary of their character: name, class and profile picture (null without one).
    public function test_members_list_includes_each_members_character(): void
    {
        $admin = User::factory()->create(['name' => 'Aria']);
        $player = User::factory()->create(['name' => 'Bram']);
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        $character = $this->characterFor($player, $id);
        $character->forceFill(['profile_picture_path' => 'characters/gorthar.png'])->save();

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/campaigns/{$id}/members")
            ->assertOk()
            ->assertJsonPath('data.0.character', null)
            ->assertJsonPath('data.1.character.id', $character->id)
            ->assertJsonPath('data.1.character.character_name', "Gor'thar")
            ->assertJsonPath('data.1.character.class_name', $this->ranger->class_name)
            ->assertJsonPath('data.1.character.profile_picture_url', Storage::disk('public')->url('characters/gorthar.png'));
    }

    // ---- POST /campaigns/{campaign}/characters (the step form) ---------------------------

    /** @return array<string, mixed> A valid body, as the web app sends it. */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'character_name' => 'Elowen',
            'race_id' => $this->race->race_id,
            'alignment' => 'Neutral Good',
            'character_biography' => null,
            'class_id' => $this->ranger->class_id,
            'subclass_id' => $this->hunter->subclass_id,
            'strength' => 12, 'dexterity' => 16, 'constitution' => 14,
            'intelligence' => 10, 'wisdom' => 15, 'charisma' => 8,
            'proficiency_bonus' => 2,
            'saving_throw_proficiencies' => ['str', 'dex'],
            'skill_proficiencies' => ['perception', 'stealth', 'survival'],
            'skill_expertise' => ['stealth'],
            'saving_throw_expertise' => ['dex'],
        ], $overrides);
    }

    public function test_member_creates_their_character_and_campaign_reports_it(): void
    {
        $admin = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        Sanctum::actingAs($player);
        $characterId = $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload([
            // Ownership comes from the login and URL; a user_id in the body is ignored.
            'user_id' => $admin->id,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.character_name', 'Elowen')
            ->assertJsonPath('data.user_id', $player->id)
            ->assertJsonPath('data.campaign_id', $id)
            ->assertJsonPath('data.race.name', 'Elf (Wood)')
            ->assertJsonPath('data.character_class.name', 'Ranger')
            ->assertJsonPath('data.subclass.name', 'Hunter')
            ->assertJsonPath('data.abilities.dex', 16)
            ->assertJsonPath('data.saving_throw_proficiencies', ['str', 'dex'])
            ->assertJsonPath('data.skill_proficiencies', ['perception', 'stealth', 'survival'])
            ->assertJsonPath('data.skill_expertise', ['stealth'])
            ->assertJsonPath('data.saving_throw_expertise', ['dex'])
            ->json('data.id');

        $this->getJson("/api/v1/campaigns/{$id}")
            ->assertOk()
            ->assertJsonPath('data.my_character_id', $characterId);
    }

    // The edges of the 5-25 range are allowed.
    public function test_scores_of_exactly_5_and_25_are_accepted(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload([
            'strength' => 25,
            'dexterity' => 5,
        ]))->assertCreated();
    }

    public function test_second_character_in_the_same_campaign_is_refused(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload())->assertCreated();
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('character_name');
    }

    public function test_invalid_scores_and_proficiency_keys_are_rejected(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload([
            'class_id' => null,
            // Just outside the 5-25 creation range on both ends.
            'strength' => 26,
            'dexterity' => 4,
            'saving_throw_proficiencies' => ['str', 'luck'],
            'skill_proficiencies' => ['stealth', 'stealth'],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'class_id', 'strength', 'dexterity',
                'saving_throw_proficiencies.1', 'skill_proficiencies.1',
            ]);
    }

    public function test_race_and_class_must_be_pickable_rules_of_the_campaigns_ruleset(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        // A group row like plain "Dwarf" can't be picked, only its subraces.
        $dwarf = DndRace::factory()->notSelectable()->create();
        // The 2024 version of a class is a different row: not allowed in a 2014 campaign.
        $ranger2024 = DndClass::factory()->create(['ruleset' => '2024', 'slug' => 'ranger', 'class_name' => 'Ranger']);
        $race2024 = DndRace::factory()->create(['ruleset' => '2024']);

        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload(['race_id' => $dwarf->race_id]))
            ->assertJsonValidationErrors('race_id');
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload(['race_id' => $race2024->race_id]))
            ->assertJsonValidationErrors('race_id');
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload([
            'class_id' => $ranger2024->class_id, 'subclass_id' => null,
        ]))->assertJsonValidationErrors('class_id');
    }

    public function test_subclass_must_belong_to_the_chosen_class(): void
    {
        $id = $this->campaignFor(User::factory()->create());
        $champion = DndSubclass::factory()->create(); // belongs to some other class

        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload(['subclass_id' => $champion->subclass_id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subclass_id');

        // No subclass at all is fine (it's usually picked at level 3).
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload(['subclass_id' => null]))
            ->assertCreated()
            ->assertJsonPath('data.subclass', null);
    }

    public function test_expertise_requires_proficiency_in_that_skill(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        // Arcana is not in skill_proficiencies, so it can't have expertise.
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload([
            'skill_expertise' => ['stealth', 'arcana'],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('skill_expertise.1')
            ->assertJsonMissingValidationErrors('skill_expertise.0');

        // Same rule for saving throws: CHA is not a proficient save here.
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload([
            'saving_throw_expertise' => ['dex', 'cha'],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('saving_throw_expertise.1')
            ->assertJsonMissingValidationErrors('saving_throw_expertise.0');
    }

    public function test_images_are_stored_and_returned_as_urls(): void
    {
        Storage::fake('public'); // a throwaway disk, nothing touches the real storage folder
        $id = $this->campaignFor(User::factory()->create());

        $response = $this->post("/api/v1/campaigns/{$id}/characters", $this->payload([
            'character_image' => UploadedFile::fake()->image('elowen.png', 600, 800),
            'profile_picture' => UploadedFile::fake()->image('elowen-face.jpg', 200, 200),
        ]), ['Accept' => 'application/json'])->assertCreated();

        $character = Character::findOrFail($response->json('data.id'));
        Storage::disk('public')->assertExists($character->character_image_path);
        Storage::disk('public')->assertExists($character->profile_picture_path);
        $this->assertStringStartsWith("characters/{$character->id}/", $character->profile_picture_path);
        $this->assertSame(
            Storage::disk('public')->url($character->profile_picture_path),
            $response->json('data.profile_picture_url'),
        );
    }

    public function test_images_are_optional_and_null_without_upload(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.character_image_url', null)
            ->assertJsonPath('data.profile_picture_url', null);
    }

    public function test_non_images_and_huge_files_are_rejected(): void
    {
        Storage::fake('public');
        $id = $this->campaignFor(User::factory()->create());

        $this->post("/api/v1/campaigns/{$id}/characters", $this->payload([
            'character_image' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf'),
            'profile_picture' => UploadedFile::fake()->image('huge.jpg')->size(6000), // KB
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['character_image', 'profile_picture']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_form_data_without_proficiency_lists_means_none(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        // Like the web app's multipart request when nothing was ticked: the lists are absent.
        $body = collect($this->payload())
            ->except(['saving_throw_proficiencies', 'saving_throw_expertise', 'skill_proficiencies', 'skill_expertise'])
            ->all();

        $this->post("/api/v1/campaigns/{$id}/characters", $body, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.skill_proficiencies', [])
            ->assertJsonPath('data.saving_throw_expertise', []);
    }

    public function test_outsider_cannot_create_a_character(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/campaigns/{$id}/characters", $this->payload())->assertForbidden();
    }
}
