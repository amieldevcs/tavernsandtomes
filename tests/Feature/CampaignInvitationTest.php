<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\User;
use App\Notifications\CampaignInvitationAcceptedNotification;
use App\Notifications\CampaignInvitationNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CampaignInvitationTest extends TestCase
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

    public function test_admin_can_invite_an_existing_user_and_a_new_email(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $existing = User::factory()->create(['email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", [
            'emails' => ['Alma@Example.com ', 'newcomer@example.com'],
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'pending');

        // Emails are stored lowercase and trimmed.
        $this->assertDatabaseHas('campaign_invitations', ['campaign_id' => $id, 'email' => 'alma@example.com']);

        // Existing user: notified directly (email + in-app). New email: email only ("on demand").
        Notification::assertSentTo($existing, CampaignInvitationNotification::class);
        Notification::assertSentOnDemand(CampaignInvitationNotification::class);
    }

    public function test_only_an_admin_can_invite(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        Sanctum::actingAs($player);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['x@example.com']])
            ->assertForbidden();
    }

    public function test_members_are_skipped_and_reinviting_does_not_duplicate(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $id = $this->campaignFor($admin);

        // Inviting yourself (already a member) is skipped.
        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['admin@example.com']])
            ->assertCreated()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('skipped.0.reason', 'already_member');

        // Inviting the same new email twice keeps ONE pending invitation.
        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['new@example.com']])->assertCreated();
        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['new@example.com']])->assertCreated();

        $this->assertSame(1, CampaignInvitation::where('email', 'new@example.com')->count());
    }

    public function test_invitee_can_preview_then_accept(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();
        $token = CampaignInvitation::firstOrFail()->token;

        // Public preview: no login needed.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/invitations/{$token}")
            ->assertOk()
            ->assertJsonPath('data.campaign_name', 'Lord of the Seeds')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.account_exists', true);

        Sanctum::actingAs($invitee);

        $this->postJson("/api/v1/invitations/{$token}/accept")
            ->assertOk()
            ->assertJsonPath('data.campaign_id', $id);

        // A plain player, not an admin; and it became their current campaign.
        $this->assertDatabaseHas('campaign_members', [
            'campaign_id' => $id,
            'user_id' => $invitee->id,
            'role' => 'player',
            'is_admin' => false,
        ]);
        $this->assertSame($id, $invitee->fresh()->current_campaign_id);
        $this->assertNotNull(CampaignInvitation::firstOrFail()->accepted_at);

        // Single use.
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertStatus(410);
    }

    public function test_a_different_account_cannot_accept(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();
        $token = CampaignInvitation::firstOrFail()->token;

        Sanctum::actingAs($stranger);

        $this->postJson("/api/v1/invitations/{$token}/accept")->assertForbidden();
        $this->assertDatabaseMissing('campaign_members', ['campaign_id' => $id, 'user_id' => $stranger->id]);
    }

    public function test_expired_and_cancelled_invitations_cannot_be_accepted(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();
        $invitation = CampaignInvitation::firstOrFail();

        // Expired
        $invitation->forceFill(['expires_at' => now()->subDay()])->save();
        Sanctum::actingAs($invitee);
        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")->assertStatus(410);

        // Cancelled by the admin
        $invitation->forceFill(['expires_at' => now()->addDay()])->save();
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/v1/campaigns/{$id}/invitations/{$invitation->invitation_id}")->assertNoContent();

        Sanctum::actingAs($invitee);
        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")->assertStatus(410);
    }

    public function test_invitee_can_decline(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();
        $token = CampaignInvitation::firstOrFail()->token;

        Sanctum::actingAs($invitee);
        $this->postJson("/api/v1/invitations/{$token}/decline")->assertNoContent();

        $this->assertSame('declined', CampaignInvitation::firstOrFail()->status());
        $this->assertDatabaseMissing('campaign_members', ['campaign_id' => $id, 'user_id' => $invitee->id]);
    }

    public function test_the_inviter_is_notified_when_the_invitation_is_accepted(): void
    {
        // No Notification::fake() here: the real row must reach the inviter's bell.
        $admin = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $invitee = User::factory()->create(['name' => 'Alma', 'email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($otherAdmin, isAdmin: true);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();
        $token = CampaignInvitation::firstOrFail()->token;

        Sanctum::actingAs($invitee);
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertOk();
        // The invitee's own invitation is answered, so their bell is quiet again.
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
        // A second try is refused and must not notify again.
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertStatus(410);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.type', 'CampaignInvitationAcceptedNotification')
            ->assertJsonPath('data.0.data.accepted_by', 'Alma')
            ->assertJsonPath('data.0.data.campaign_id', $id)
            ->assertJsonPath('data.0.data.campaign_name', 'Lord of the Seeds');

        // Only the person who sent the invitation hears about it.
        $this->assertSame(0, $otherAdmin->notifications()->count());
    }

    public function test_declining_does_not_notify_the_inviter(): void
    {
        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();

        Sanctum::actingAs($invitee);
        $this->postJson('/api/v1/invitations/'.CampaignInvitation::firstOrFail()->token.'/decline')->assertNoContent();

        $this->assertSame(0, $admin->notifications()->count());
    }

    public function test_accepting_still_works_when_the_inviter_is_gone(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'alma@example.com']);
        $id = $this->campaignFor($admin);

        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => ['alma@example.com']])->assertCreated();
        $invitation = CampaignInvitation::firstOrFail();
        $invitation->forceFill(['invited_by' => null])->save(); // what nullOnDelete() leaves behind

        Sanctum::actingAs($invitee);
        $this->postJson("/api/v1/invitations/{$invitation->token}/accept")->assertOk();

        Notification::assertNotSentTo($admin, CampaignInvitationAcceptedNotification::class);
    }

    // Invites $email, logs the admin out and returns the token from the "email".
    private function invitedGuest(string $email): string
    {
        $id = $this->campaignFor(User::factory()->create());
        $this->postJson("/api/v1/campaigns/{$id}/invitations", ['emails' => [$email]])->assertCreated();
        $this->app['auth']->forgetGuards();

        return CampaignInvitation::firstOrFail()->token;
    }

    private function register(string $email, ?string $token): User
    {
        $this->postJson('/register', [
            'name' => 'Newcomer',
            'email' => $email,
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'invitation_token' => $token,
        ])->assertCreated();

        return User::where('email', $email)->firstOrFail();
    }

    public function test_registering_through_an_invitation_verifies_the_email_and_can_accept(): void
    {
        Notification::fake();
        $token = $this->invitedGuest('new@example.com');

        $user = $this->register('new@example.com', $token);

        $this->assertTrue($user->hasVerifiedEmail());
        Notification::assertNotSentTo($user, VerifyEmail::class);

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/invitations/{$token}/accept")->assertOk();
    }

    public function test_an_invitation_token_does_not_verify_another_email(): void
    {
        Notification::fake();
        $token = $this->invitedGuest('new@example.com');

        $user = $this->register('someone-else@example.com', $token);

        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_an_expired_invitation_token_does_not_verify_the_email(): void
    {
        Notification::fake();
        $token = $this->invitedGuest('new@example.com');
        CampaignInvitation::firstOrFail()->forceFill(['expires_at' => now()->subDay()])->save();

        $this->assertFalse($this->register('new@example.com', $token)->hasVerifiedEmail());
    }
}
