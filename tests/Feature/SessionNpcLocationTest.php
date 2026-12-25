<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CampaignRole;
use App\Models\Campaign;
use App\Models\GameSession;
use App\Models\Npc;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * "NPCs met" and "in-game locations" on a session.
 */
class SessionNpcLocationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $player;

    private Campaign $campaign;

    private GameSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->player = User::factory()->create();

        $this->campaign = Campaign::create([
            'campaign_name' => 'Lord of the Seeds',
            'description' => 'Test',
            'created_by' => $this->admin->id,
        ]);
        $this->campaign->addMember($this->admin, CampaignRole::Player, isAdmin: true);
        $this->campaign->addMember($this->player);

        $this->session = $this->campaign->gameSessions()->create([
            'session_number' => 1,
            'session_date' => now()->toDateString(),
        ]);
    }

    private function url(string $what): string
    {
        return "/api/v1/game-sessions/{$this->session->session_id}/{$what}";
    }

    public function test_attaching_an_npc_by_name_reuses_the_campaign_npc(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson($this->url('npcs'), ['name' => 'Elminster', 'notes' => 'Gave us a map'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Elminster')
            ->assertJsonPath('data.notes', 'Gave us a map')
            ->json('data.id');

        // Different case, same NPC; attaching twice doesn't duplicate.
        $this->postJson($this->url('npcs'), ['name' => ' elminster '])
            ->assertCreated()
            ->assertJsonPath('data.id', $id);

        // A second session can meet the same NPC.
        $next = $this->campaign->gameSessions()->create(['session_number' => 2, 'session_date' => now()->toDateString()]);
        $this->postJson("/api/v1/game-sessions/{$next->session_id}/npcs", ['name' => 'Elminster'])
            ->assertJsonPath('data.id', $id);

        $this->assertSame(1, Npc::count());
        $this->getJson($this->url('npcs'))->assertOk()->assertJsonCount(1, 'data');

        // Shows up on the session itself too.
        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")
            ->assertJsonPath('data.npcs.0.name', 'Elminster');
    }

    public function test_detaching_keeps_the_npc_in_the_campaign(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson($this->url('npcs'), ['name' => 'Elminster'])->json('data.id');

        $this->deleteJson($this->url("npcs/{$id}"))->assertNoContent();

        $this->getJson($this->url('npcs'))->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('npcs', ['npc_id' => $id]);

        // No longer attached -> 404 (scopeBindings).
        $this->deleteJson($this->url("npcs/{$id}"))->assertNotFound();
    }

    public function test_locations_work_the_same_way(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson($this->url('locations'), ['name' => 'Waterdeep', 'type' => 'city'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'city')
            ->json('data.id');

        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")
            ->assertJsonPath('data.in_game_location.0.name', 'Waterdeep');

        $this->deleteJson($this->url("locations/{$id}"))->assertNoContent();
        $this->getJson($this->url('locations'))->assertJsonCount(0, 'data');
    }

    public function test_a_player_can_read_but_not_attach_or_detach(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson($this->url('npcs'), ['name' => 'Elminster'])->json('data.id');

        Sanctum::actingAs($this->player);

        $this->getJson($this->url('npcs'))->assertOk();
        $this->getJson($this->url('locations'))->assertOk();
        $this->postJson($this->url('npcs'), ['name' => 'Drizzt'])->assertForbidden();
        $this->postJson($this->url('locations'), ['name' => 'Neverwinter'])->assertForbidden();
        $this->deleteJson($this->url("npcs/{$id}"))->assertForbidden();
    }

    public function test_an_outsider_is_forbidden(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson($this->url('npcs'))->assertForbidden();
        $this->getJson($this->url('locations'))->assertForbidden();
        $this->postJson($this->url('npcs'), ['name' => 'Drizzt'])->assertForbidden();
    }
}
