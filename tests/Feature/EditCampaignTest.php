<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EditCampaignTest extends TestCase
{
    use RefreshDatabase;

    // Creates a campaign through the real API so the creator is its admin.
    private function campaignFor(User $admin): string
    {
        Sanctum::actingAs($admin);

        return $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'A test campaign.'])
            ->assertCreated()
            ->json('data.campaign_id');
    }

    public function test_admin_can_edit_a_campaign_that_has_not_started(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        $this->patchJson("/api/v1/campaigns/{$id}", [
            'campaign_name' => 'Curse of the Seeds',
            'description' => 'Now with more curses.',
            'ruleset' => '2024',
        ])
            ->assertOk()
            ->assertJsonPath('data.campaign_name', 'Curse of the Seeds')
            ->assertJsonPath('data.ruleset', '2024');
    }

    public function test_description_cannot_be_blanked(): void
    {
        $id = $this->campaignFor(User::factory()->create());

        $this->patchJson("/api/v1/campaigns/{$id}", ['description' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');
    }

    public function test_player_and_outsider_cannot_edit_or_view(): void
    {
        $admin = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        // A member who is not an admin can read but not edit.
        Sanctum::actingAs($player);
        $this->getJson("/api/v1/campaigns/{$id}")->assertOk();
        $this->patchJson("/api/v1/campaigns/{$id}", ['campaign_name' => 'Mine now'])->assertForbidden();

        // Someone outside the campaign can do neither (show used to be open to everyone).
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/campaigns/{$id}")->assertForbidden();
        $this->patchJson("/api/v1/campaigns/{$id}", ['campaign_name' => 'Mine now'])->assertForbidden();
        $this->deleteJson("/api/v1/campaigns/{$id}")->assertForbidden();
    }

    public function test_started_campaign_is_locked_but_invites_still_work(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $dm = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($dm);
        $this->postJson("/api/v1/campaigns/{$id}/start", ['assigned_dungeon_master' => $dm->id])->assertOk();

        $this->patchJson("/api/v1/campaigns/{$id}", ['campaign_name' => 'Too late'])
            ->assertForbidden()
            ->assertJsonPath('message', 'A campaign cannot be edited after it has started.');

        // Inviting is a different ability and stays open after Start.
        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['late@example.com']])
            ->assertCreated();
    }

    public function test_invitation_list_puts_accepted_first_and_flags_characters(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $hero = User::factory()->create(['email' => 'hero@example.com', 'email_verified_at' => now()]);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", [
            'emails' => ['hero@example.com', 'waiting@example.com', 'gone@example.com'],
        ])->assertCreated();

        // hero accepts and makes a character in this campaign.
        $token = CampaignInvitation::where('email', 'hero@example.com')->value('token');
        Sanctum::actingAs($hero);
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertOk();
        // forceCreate: user_id/campaign_id are not mass-assignable (the API sets them).
        Character::forceCreate([
            'character_name' => 'Gor\'thar', 'user_id' => $hero->id, 'campaign_id' => $id,
            'race_id' => DndRace::factory()->create()->race_id, 'alignment' => 'Chaotic good',
            'character_biography' => '...', 'class_id' => DndClass::factory()->create()->class_id,
        ]);

        // The admin cancels one invitation: it disappears from the list.
        Sanctum::actingAs($admin);
        $gone = CampaignInvitation::where('email', 'gone@example.com')->value('invitation_id');
        $this->deleteJson("/api/v1/campaigns/{$id}/invitations/{$gone}")->assertNoContent();

        $this->getJson("/api/v1/campaigns/{$id}/invitations")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.email', 'hero@example.com')
            ->assertJsonPath('data.0.status', 'accepted')
            ->assertJsonPath('data.0.has_character', true)
            ->assertJsonPath('data.1.email', 'waiting@example.com')
            ->assertJsonPath('data.1.status', 'pending')
            ->assertJsonPath('data.1.has_character', false);
    }

    public function test_only_admin_sees_the_invitation_list(): void
    {
        $admin = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        Sanctum::actingAs($player);
        $this->getJson("/api/v1/campaigns/{$id}/invitations")->assertForbidden();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/campaigns/{$id}/invitations")->assertForbidden();
    }
}
