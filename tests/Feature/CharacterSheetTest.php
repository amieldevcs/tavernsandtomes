<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\CharacterNote;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /characters/{character} (the sheet) and /characters/{character}/notes (the diary).
class CharacterSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $player;
    private User $partyMember;
    private Character $character;

    protected function setUp(): void
    {
        parent::setUp();

        // A subrace, so inheriting from the parent race is covered too.
        $elf = DndRace::factory()->create(['race_name' => 'Elf', 'slug' => 'elf', 'is_selectable' => false]);
        $elf->features()->createMany([
            ['feature_name' => 'Speed', 'description' => 'Your base walking speed is 30 feet.'],
            ['feature_name' => 'Trance', 'description' => 'Elves do not sleep.'],
        ]);
        $woodElf = DndRace::factory()->create([
            'race_name' => 'Elf (Wood)', 'slug' => 'elf-wood', 'parent_race_id' => $elf->race_id,
        ]);
        $woodElf->features()->create(['feature_name' => 'Speed', 'description' => 'Your base walking speed is 35 feet.']);

        $ranger = DndClass::factory()->create(['class_name' => 'Ranger', 'slug' => 'ranger', 'hit_die' => 10]);
        $ranger->features()->createMany([
            ['feature_name' => 'Extra Attack', 'class_level' => 5, 'description' => 'Attack twice.'],
            ['feature_name' => 'Favored Enemy', 'class_level' => 1, 'description' => 'You know your foe.'],
        ]);
        $hunter = DndSubclass::factory()->for($ranger, 'dndClass')
            ->create(['subclass_name' => 'Hunter', 'slug' => 'hunter']);
        $hunter->features()->create(['feature_name' => "Hunter's Prey", 'subclass_level' => 3, 'description' => 'Pick one.']);

        $this->player = User::factory()->create();
        $this->partyMember = User::factory()->create();

        Sanctum::actingAs($this->player);
        $campaignId = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'Test.'])
            ->assertCreated()->json('data.campaign_id');
        Campaign::findOrFail($campaignId)->addMember($this->partyMember);

        $this->character = Character::forceCreate([
            'character_name' => 'Elowen',
            'user_id' => $this->player->id,
            'campaign_id' => $campaignId,
            'race_id' => $woodElf->race_id,
            'alignment' => 'Chaotic Good',
            'class_id' => $ranger->class_id,
            'subclass_id' => $hunter->subclass_id,
        ]);
    }

    private function url(string $suffix = ''): string
    {
        return "/api/v1/characters/{$this->character->id}{$suffix}";
    }

    private function noteFor(array $attributes = []): CharacterNote
    {
        return $this->character->notes()->create([
            'title' => 'The old mill', 'body' => 'It burned.', 'color' => 'crimson', 'entry_date' => '2026-12-20', ...$attributes,
        ]);
    }

    public function test_sheet_has_level_speed_and_hit_die(): void
    {
        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.character_name', 'Elowen')
            ->assertJsonPath('data.level', 1)
            ->assertJsonPath('data.speed', 35) // the subrace's Speed wins over the parent's 30
            ->assertJsonPath('data.classes.0.hit_die', 10);
    }

    public function test_race_traits_include_the_parent_races_without_duplicates(): void
    {
        $traits = $this->getJson($this->url())->assertOk()->json('data.race_traits');

        $this->assertSame(['Trance', 'Speed'], array_column($traits, 'name'));
    }

    public function test_speed_falls_back_to_the_race_description(): void
    {
        $race = DndRace::factory()->create(['description' => 'Medium humanoid, walking speed 25 ft.']);
        $this->character->forceFill(['race_id' => $race->race_id])->save();

        $this->getJson($this->url())->assertOk()->assertJsonPath('data.speed', 25);
    }

    public function test_only_features_up_to_the_characters_level_are_listed(): void
    {
        $names = fn () => array_column($this->getJson($this->url())->assertOk()->json('data.class_features'), 'name');

        $this->assertSame(['Favored Enemy'], $names());

        $this->character->forceFill(['level' => 5])->save();
        $this->assertSame(['Favored Enemy', "Hunter's Prey", 'Extra Attack'], $names());
    }

    public function test_party_members_can_read_the_sheet_but_outsiders_cannot(): void
    {
        Sanctum::actingAs($this->partyMember);
        $this->getJson($this->url())->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_player_can_write_edit_and_delete_a_note(): void
    {
        $id = $this->postJson($this->url('/notes'), [
            'title' => 'A strange map', 'body' => 'Found in the cellar.', 'color' => 'amber', 'entry_date' => '2026-12-21',
        ])
            ->assertCreated()
            ->assertJsonPath('data.entry_date', '2026-12-21')
            ->json('data.id');

        // Partial edit: color null takes the ribbon off and leaves the title alone.
        $this->patchJson($this->url("/notes/{$id}"), ['color' => null])
            ->assertOk()
            ->assertJsonPath('data.color', null)
            ->assertJsonPath('data.title', 'A strange map');

        $this->deleteJson($this->url("/notes/{$id}"))->assertNoContent();
        $this->assertDatabaseCount('character_notes', 0);
    }

    public function test_notes_are_listed_newest_first(): void
    {
        $this->noteFor(['title' => 'Old', 'entry_date' => '2026-12-01']);
        $this->noteFor(['title' => 'New', 'entry_date' => '2026-12-21']);

        $titles = array_column($this->getJson($this->url('/notes'))->assertOk()->json('data'), 'title');
        $this->assertSame(['New', 'Old'], $titles);
    }

    public function test_a_note_needs_a_title_a_date_and_a_known_color(): void
    {
        $this->postJson($this->url('/notes'), ['color' => 'rainbow'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'color', 'entry_date']);
    }

    // Private even from the rest of the party.
    public function test_the_diary_is_only_for_the_characters_player(): void
    {
        $note = $this->noteFor();
        Sanctum::actingAs($this->partyMember);

        $this->getJson($this->url('/notes'))->assertForbidden();
        $this->postJson($this->url('/notes'), ['title' => 'x', 'entry_date' => '2026-12-21'])->assertForbidden();
        $this->patchJson($this->url("/notes/{$note->character_note_id}"), ['title' => 'x'])->assertForbidden();
        $this->deleteJson($this->url("/notes/{$note->character_note_id}"))->assertForbidden();
    }

    public function test_a_note_of_another_character_is_not_found(): void
    {
        $note = $this->noteFor();
        $other = Character::forceCreate([
            'character_name' => 'Bram',
            'user_id' => $this->player->id,
            'race_id' => $this->character->race_id,
            'alignment' => 'True Neutral',
            'class_id' => $this->character->class_id,
        ]);

        $this->deleteJson("/api/v1/characters/{$other->id}/notes/{$note->character_note_id}")->assertNotFound();
    }
}
