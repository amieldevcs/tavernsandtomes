<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StartCampaignTest extends TestCase
{
    use RefreshDatabase;

    // Builds a not-yet-started campaign through the real API: creator (admin) + one player.
    private function draftCampaign(User $creator, User $player): string
    {
        Sanctum::actingAs($creator);

        $id = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'A test campaign.'])
            ->assertCreated()
            ->json('data.campaign_id');

        Campaign::findOrFail($id)->members()->attach($player->id, [
            'role' => 'player',
            'joined_at' => now(),
        ]);

        return $id;
    }

    public function test_new_campaign_has_no_dm_and_no_start_date(): void
    {
        $creator = User::factory()->create();
        Sanctum::actingAs($creator);

        $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Draft', 'description' => 'A draft campaign.'])
            ->assertCreated()
            ->assertJsonPath('data.created_by', $creator->id)
            ->assertJsonPath('data.is_creator', true)
            ->assertJsonPath('data.is_admin', true)
            ->assertJsonPath('data.is_started', false)
            ->assertJsonPath('data.assigned_dungeon_master', null)
            ->assertJsonPath('data.campaign_start_date', null);
    }

    public function test_admin_can_start_a_campaign(): void
    {
        $creator = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->draftCampaign($creator, $player);

        $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $player->id])
            ->assertOk()
            ->assertJsonPath('data.is_started', true)
            ->assertJsonPath('data.assigned_dungeon_master', $player->id);

        $this->assertNotNull(Campaign::find($id)->campaign_start_date);
        $this->assertDatabaseHas('campaign_members', ['campaign_id' => $id, 'user_id' => $player->id, 'role' => 'dm']);
        $this->assertDatabaseHas('game_sessions', ['campaign_id' => $id, 'session_number' => 1]);
        $this->assertDatabaseHas('game_session_events', ['log_action' => 'Campaign started']);
    }

    public function test_only_an_admin_can_start(): void
    {
        $creator = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->draftCampaign($creator, $player);

        Sanctum::actingAs($player); // a member, but not an admin

        $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $player->id])
            ->assertForbidden();
    }

    public function test_the_dm_must_be_a_member(): void
    {
        $creator = User::factory()->create();
        $player = User::factory()->create();
        $stranger = User::factory()->create();
        $id = $this->draftCampaign($creator, $player);

        Sanctum::actingAs($creator);

        $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $stranger->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assigned_dungeon_master');
    }

    public function test_a_campaign_cannot_be_started_twice(): void
    {
        $creator = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->draftCampaign($creator, $player);

        $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $player->id])->assertOk();

        $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $creator->id])
            ->assertStatus(409);
    }

    public function test_several_story_writers_can_be_chosen_at_the_start(): void
    {
        [$creator, $player, $other] = User::factory()->count(3)->create();
        $id = $this->draftCampaign($creator, $player);
        Campaign::findOrFail($id)->members()->attach($other->id, ['role' => 'player', 'joined_at' => now()]);

        $this->postJson("/api/v1/campaigns/{$id}/start", [
            'assigned_dungeon_master' => $player->id,
            'story_writers' => [$player->id, $other->id],
        ])->assertOk();

        // The DM keeps the dm role next to the story writer flag.
        $this->assertDatabaseHas('campaign_members', ['campaign_id' => $id, 'user_id' => $player->id, 'role' => 'dm', 'is_story_writer' => true]);
        $this->assertDatabaseHas('campaign_members', ['campaign_id' => $id, 'user_id' => $other->id, 'is_story_writer' => true]);
        $this->assertDatabaseHas('campaign_members', ['campaign_id' => $id, 'user_id' => $creator->id, 'is_story_writer' => false]);
    }

    public function test_starting_changes_story_writers_only_when_they_are_sent(): void
    {
        foreach ([[[], true], [['story_writers' => []], false]] as [$extra, $stillWriter]) {
            [$creator, $player] = User::factory()->count(2)->create();
            $id = $this->draftCampaign($creator, $player);
            Campaign::findOrFail($id)->members()->updateExistingPivot($player->id, ['is_story_writer' => true]);

            $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $creator->id, ...$extra])->assertOk();

            $this->assertDatabaseHas('campaign_members', ['campaign_id' => $id, 'user_id' => $player->id, 'is_story_writer' => $stillWriter]);
        }
    }

    public function test_a_story_writer_must_be_a_member(): void
    {
        [$creator, $player, $stranger] = User::factory()->count(3)->create();
        $id = $this->draftCampaign($creator, $player);

        $this->postJson("/api/v1/campaigns/{$id}/start", [
            'assigned_dungeon_master' => $player->id,
            'story_writers' => [$stranger->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('story_writers.0');

        $this->assertFalse(Campaign::findOrFail($id)->isStarted());
    }
}
