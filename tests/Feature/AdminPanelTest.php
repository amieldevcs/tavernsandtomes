<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CampaignRole;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\User;
use App\Services\Inventory\CampaignCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

// The admin panel at /dev_admin: who gets in, and that every page shows what the web app stored.
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['', '/users', '/campaigns', '/characters', '/sessions', '/homebrew'];

    private User $dev;

    private User $player;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        // The tests don't need the built JavaScript, and CI runs them without it.
        $this->withoutVite();

        $this->dev = User::factory()->create(['name' => 'Dev', 'email' => 'dev@example.com']);
        $this->dev->forceFill(['is_dev_user' => true])->save();
        $this->player = User::factory()->create(['name' => 'Player 100%', 'email' => 'player@example.com']);

        $this->campaign = Campaign::create(['campaign_name' => 'Lost Mine', 'description' => 'D', 'created_by' => $this->player->id,
            'campaign_start_date' => '2026-12-01'])->refresh();
        $this->campaign->addMember($this->player, CampaignRole::Player, isAdmin: true);
        $session = $this->campaign->gameSessions()->create(['session_number' => 1, 'title' => 'One', 'session_date' => today(), 'notes' => 'PRIVATE-SESSION-NOTE']);
        $session->events()->create(['log_type' => 'general', 'log_action' => 'note']);

        $hero = Character::forceCreate(['character_name' => 'Gorthar', 'user_id' => $this->player->id, 'campaign_id' => $this->campaign->campaign_id,
            'race_id' => DndRace::factory()->create(['ruleset' => '2014'])->race_id,
            'class_id' => DndClass::factory()->create(['ruleset' => '2014', 'class_name' => 'Fighter'])->class_id, 'alignment' => 'Neutral']);
        $hero->notes()->forceCreate(['character_id' => $hero->id, 'title' => 'PRIVATE-DIARY', 'body' => 'PRIVATE-DIARY', 'entry_date' => today()]);

        $catalog = new CampaignCatalog($this->campaign);
        $axe = $catalog->create(['item_name' => 'Axe of Tests', 'category' => 'weapon']);
        $hero->items()->create(['item_id' => $axe->item_id]);
        $rope = DndItem::create(['ruleset' => '2014', 'slug' => 'rope', 'item_name' => 'Rope', 'kind' => 'other', 'category' => 'gear']);
        $catalog->update($rope, ['item_name' => 'Silk Rope']);
    }

    // ---- Who gets in --------------------------------------------------------------------------

    public function test_guests_and_players_are_sent_to_the_admin_login(): void
    {
        foreach ([...self::PAGES, "/users/{$this->player->id}", "/campaigns/{$this->campaign->campaign_id}"] as $page) {
            $this->get("/dev_admin{$page}")->assertRedirect('/dev_admin/login');
        }

        $this->actingAs($this->player);
        foreach (self::PAGES as $page) {
            $this->get("/dev_admin{$page}")->assertRedirect('/dev_admin/login');
        }
        // No redirect loop: the login page still opens, and says who is signed in.
        $this->get('/dev_admin/login')->assertOk()
            ->assertInertia(fn (Page $p) => $p->component('Login')->where('signedInAs', 'player@example.com'));
    }

    public function test_a_dev_user_logs_in_and_out(): void
    {
        $this->post('/dev_admin/login', ['email' => 'DEV@example.com', 'password' => 'password'])->assertRedirect('/dev_admin');
        $this->assertAuthenticatedAs($this->dev);
        $this->get('/dev_admin/login')->assertRedirect('/dev_admin');

        $this->post('/dev_admin/logout')->assertRedirect('/dev_admin/login');
        $this->assertGuest();
    }

    public function test_a_player_gets_the_same_answer_as_a_wrong_password(): void
    {
        $this->post('/dev_admin/login', ['email' => 'player@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
        $this->post('/dev_admin/login', ['email' => 'dev@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->assertGuest();
    }

    public function test_too_many_wrong_passwords_block_the_login_for_a_while(): void
    {
        foreach (range(1, 5) as $_) {
            $this->post('/dev_admin/login', ['email' => 'dev@example.com', 'password' => 'wrong']);
        }
        $this->post('/dev_admin/login', ['email' => 'dev@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_access_can_only_be_given_with_the_command(): void
    {
        $this->artisan('dev-user', ['email' => 'Player@example.com'])->assertSuccessful();
        $this->assertTrue($this->player->refresh()->is_dev_user);
        $this->actingAs($this->player)->get('/dev_admin')->assertOk();

        // Taking it away works at once, also for somebody who is logged in.
        $this->artisan('dev-user', ['email' => 'player@example.com', '--remove' => true])->assertSuccessful();
        $this->player->refresh();
        $this->get('/dev_admin')->assertRedirect('/dev_admin/login');
        $this->artisan('dev-user', ['email' => 'nobody@example.com'])->assertFailed();
    }

    public function test_nobody_can_register_as_a_dev_user(): void
    {
        $this->postJson('/register', ['name' => 'Sneaky', 'email' => 'sneaky@example.com', 'password' => 'Str0ng-password!',
            'password_confirmation' => 'Str0ng-password!', 'is_dev_user' => true])->assertCreated();
        $this->assertFalse(User::firstWhere('email', 'sneaky@example.com')->is_dev_user);
    }

    // ---- What the pages show ------------------------------------------------------------------

    public function test_the_dashboard_counts_everything(): void
    {
        $this->actingAs($this->dev)->get('/dev_admin')->assertOk()->assertInertia(fn (Page $p) => $p->component('Dashboard')
            ->where('totals.users', ['total' => 2, 'week' => 2])
            ->where('totals.campaigns.total', 1)
            ->where('totals.characters.total', 1)
            ->where('totals.sessions.total', 1)
            ->where('totals.homebrew.total', 2)
            ->has('signups', 12)->where('signups.11.count', 2)->where('signups.10.count', 0)
            ->where('sessions.11.count', 1)
            // The two homebrew items aren't rules data.
            ->where('rules.0.items', 1));
    }

    public function test_the_lists_can_be_searched_filtered_and_sorted(): void
    {
        $this->actingAs($this->dev);
        $names = fn (string $url): array => array_column($this->get("/dev_admin/{$url}")->assertOk()->inertiaProps('rows.data'), 'name');

        $this->assertSame(['Dev', 'Player 100%'], $names('users?sort=name&direction=asc'));
        $this->assertSame(['Player 100%', 'Dev'], $names('users?sort=campaigns_count&direction=desc'));
        $this->assertSame(['Player 100%'], $names('users?search=PLAYER'));
        // % is a letter here, not "anything".
        $this->assertSame(['Player 100%'], $names('users?search=%25'));
        $this->assertSame(['Dev'], $names('users?status=dev'));
        $this->assertSame([], $names('users?status=unverified'));

        $this->assertSame(['Lost Mine'], $names('campaigns?status=running&sort=homebrew_count'));
        $this->assertSame([], $names('campaigns?status=not_started'));
        $this->assertSame(['Gorthar'], $names('characters?class=Fighter&search=player'));
        $this->assertSame(['Axe of Tests'], $names('homebrew?type=new&sort=owned_count'));
        $this->assertSame(['Silk Rope'], $names('homebrew?type=edit&kind=other'));
        $this->get('/dev_admin/sessions?search=lost&status=in_progress&sort=events_count')->assertOk()
            ->assertInertia(fn (Page $p) => $p->has('rows.data', 1)->where('rows.data.0.events', 1));

        // Nonsense in the URL is ignored.
        foreach (self::PAGES as $page) {
            $this->get("/dev_admin{$page}?search[]=x&sort=password&direction=sideways&status=x&page=-1")->assertOk();
        }
    }

    public function test_homebrew_says_what_it_replaces_and_who_has_it(): void
    {
        $this->actingAs($this->dev)->get('/dev_admin/homebrew?sort=item_name&direction=asc')->assertOk()->assertInertia(fn (Page $p) => $p
            ->where('rows.data.0.name', 'Axe of Tests')->where('rows.data.0.original', null)->where('rows.data.0.owned', 1)
            ->where('rows.data.0.campaign.name', 'Lost Mine')
            ->where('rows.data.1.name', 'Silk Rope')->where('rows.data.1.original', 'Rope')->where('rows.data.1.owned', 0));
    }

    public function test_the_detail_pages(): void
    {
        $this->actingAs($this->dev);
        $this->get("/dev_admin/users/{$this->player->id}")->assertOk()->assertInertia(fn (Page $p) => $p->component('Users/Show')
            ->where('user.email', 'player@example.com')->missing('user.password')->has('campaigns', 1)->has('characters', 1));
        $this->get("/dev_admin/campaigns/{$this->campaign->campaign_id}")->assertOk()->assertInertia(fn (Page $p) => $p->component('Campaigns/Show')
            ->has('members', 1)->has('characters', 1)->has('sessions', 1)->has('homebrew', 2));

        $this->get('/dev_admin/users/999999')->assertNotFound();
        $this->get('/dev_admin/users/99999999999999999999999')->assertNotFound();
        $this->get('/dev_admin/campaigns/nope')->assertNotFound();
    }

    public function test_a_deleted_campaign_can_still_be_found(): void
    {
        $this->campaign->delete();
        $this->actingAs($this->dev);

        foreach (self::PAGES as $page) {
            $this->get("/dev_admin{$page}")->assertOk();
        }
        $this->get('/dev_admin/campaigns?status=deleted')->assertInertia(fn (Page $p) => $p->where('rows.data.0.status', 'deleted'));
        $this->get('/dev_admin/campaigns?status=running')->assertInertia(fn (Page $p) => $p->has('rows.data', 0));
        $this->get('/dev_admin/characters')->assertInertia(fn (Page $p) => $p->where('rows.data.0.campaign.name', 'Lost Mine'));
        $this->get("/dev_admin/campaigns/{$this->campaign->campaign_id}")->assertOk();
    }

    public function test_private_texts_and_invitation_tokens_never_reach_the_panel(): void
    {
        $this->campaign->invitations()->create(['email' => 'friend@example.com', 'token' => 'SECRET-TOKEN',
            'invited_by' => $this->player->id, 'expires_at' => now()->addDay()]);
        $this->actingAs($this->dev);

        foreach ([...self::PAGES, "/users/{$this->player->id}", "/campaigns/{$this->campaign->campaign_id}"] as $page) {
            $this->get("/dev_admin{$page}")->assertOk()
                ->assertDontSee('PRIVATE-DIARY')->assertDontSee('PRIVATE-SESSION-NOTE')->assertDontSee('SECRET-TOKEN');
        }
    }
}
