<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CampaignRole;
use App\Models\Campaign;
use App\Models\GameSession;
use App\Models\GameSessionEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The session log API: append / edit / delete / reorder lines, computed party gold and
 * loot, and who is allowed to do what.
 */
class GameSessionLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $dm;

    private User $player;

    private User $outsider;

    private Campaign $campaign;

    private GameSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->dm = User::factory()->create();
        $this->player = User::factory()->create();
        $this->outsider = User::factory()->create();

        $this->campaign = Campaign::create([
            'campaign_name' => 'Lord of the Seeds',
            'description' => 'Test',
            'created_by' => $this->admin->id,
            'campaign_start_date' => now()->toDateString(),
        ]);
        // assigned_dungeon_master is not fillable (it's set by Start Campaign), so forceFill.
        $this->campaign->forceFill(['assigned_dungeon_master' => $this->dm->id])->save();

        $this->campaign->addMember($this->admin, CampaignRole::Player, isAdmin: true);
        $this->campaign->addMember($this->dm, CampaignRole::Dm);
        $this->campaign->addMember($this->player);

        $this->session = $this->campaign->gameSessions()->create([
            'session_number' => 1,
            'title' => 'Session 1',
            'session_date' => now()->toDateString(),
        ]);
    }

    private function eventsUrl(): string
    {
        return "/api/v1/game-sessions/{$this->session->session_id}/events";
    }

    private function addLine(array $data = []): string
    {
        return $this->postJson($this->eventsUrl(), $data + [
            'log_type' => 'general',
            'log_action' => 'note',
        ])->assertCreated()->json('data.id');
    }

    public function test_writer_appends_lines_in_order(): void
    {
        Sanctum::actingAs($this->admin);

        $first = $this->addLine(['log_action' => 'first']);
        $second = $this->addLine(['log_action' => 'second', 'log_characters' => "Gor'thar"]);

        $this->getJson($this->eventsUrl())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('data.0.position', 1)
            ->assertJsonPath('data.1.id', $second)
            ->assertJsonPath('data.1.position', 2)
            ->assertJsonPath('data.1.log_characters', "Gor'thar");
    }

    public function test_log_type_must_be_a_known_type(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson($this->eventsUrl(), ['log_type' => 'dance', 'log_action' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('log_type');
    }

    public function test_unknown_detail_keys_are_dropped_and_patch_replaces_details(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->addLine([
            'log_type' => 'combat',
            'log_action' => 'attack',
            'details' => [
                'roll' => ['die' => 'd20', 'result' => 14, 'modifier' => 3, 'hacker' => 'x'],
                'damage' => 7,
                'evil_key' => 'nope',
            ],
        ]);

        $stored = GameSessionEvent::findOrFail($id)->details;
        $this->assertSame(['die' => 'd20', 'result' => 14, 'modifier' => 3], $stored['roll']);
        $this->assertArrayNotHasKey('evil_key', $stored);

        // PATCH with details replaces the whole object: "roll" disappears.
        $this->patchJson("{$this->eventsUrl()}/{$id}", ['details' => ['damage' => 9]])
            ->assertOk()
            ->assertJsonPath('data.details', ['damage' => 9])
            ->assertJsonPath('data.log_action', 'attack'); // untouched field stays
    }

    // The quick-log kinds added for the /game-sessions/new page: Travel (destination),
    // Skill check (pass/fail) and Loot "crafted" (who received it).
    public function test_travel_skill_check_and_crafted_details_are_kept(): void
    {
        Sanctum::actingAs($this->admin);

        $travel = $this->addLine([
            'log_type' => 'exploration',
            'log_action' => 'traveled_to',
            'log_characters' => 'Party',
            'details' => ['destination' => 'Waterdeep'],
        ]);
        $check = $this->addLine([
            'log_type' => 'general',
            'log_action' => 'skill_check',
            'details' => ['roll' => ['die' => 'd20', 'result' => 12, 'purpose' => 'Perception', 'success' => false]],
        ]);
        $crafted = $this->addLine([
            'log_type' => 'loot',
            'log_action' => 'crafted',
            'details' => ['loot' => [['name' => 'Longsword', 'quantity' => 1]], 'recipient' => "Gor'thar"],
        ]);

        $this->assertSame('Waterdeep', GameSessionEvent::findOrFail($travel)->details['destination']);
        $this->assertFalse(GameSessionEvent::findOrFail($check)->details['roll']['success']);
        $this->assertSame("Gor'thar", GameSessionEvent::findOrFail($crafted)->details['recipient']);

        // Pass/fail must be a real boolean, not free text.
        $this->postJson($this->eventsUrl(), [
            'log_type' => 'general',
            'log_action' => 'skill_check',
            'details' => ['roll' => ['success' => 'maybe']],
        ])->assertUnprocessable()->assertJsonValidationErrors('details.roll.success');
    }

    public function test_writer_can_delete_a_line(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->addLine();

        $this->deleteJson("{$this->eventsUrl()}/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('game_session_events', ['game_session_event_id' => $id]);
    }

    public function test_a_line_of_another_session_is_not_found(): void
    {
        Sanctum::actingAs($this->admin);
        $other = $this->campaign->gameSessions()->create(['session_number' => 2, 'session_date' => now()->toDateString()]);
        $id = $this->addLine();

        // Right line id, wrong session in the URL -> 404 thanks to scopeBindings().
        $this->patchJson("/api/v1/game-sessions/{$other->session_id}/events/{$id}", ['note' => 'x'])
            ->assertNotFound();
    }

    public function test_reorder_rewrites_positions(): void
    {
        Sanctum::actingAs($this->admin);
        $a = $this->addLine(['log_action' => 'a']);
        $b = $this->addLine(['log_action' => 'b']);
        $c = $this->addLine(['log_action' => 'c']);

        $this->putJson("{$this->eventsUrl()}/order", ['ids' => [$c, $a, $b]])
            ->assertOk()
            ->assertJsonPath('data.0.id', $c)
            ->assertJsonPath('data.0.position', 1)
            ->assertJsonPath('data.2.id', $b);
    }

    public function test_reorder_with_a_stale_list_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);
        $a = $this->addLine();
        $b = $this->addLine();
        $this->addLine(); // the client doesn't know about this one yet

        $this->putJson("{$this->eventsUrl()}/order", ['ids' => [$b, $a]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids');
    }

    public function test_party_gold_and_loot_are_computed_from_the_log(): void
    {
        Sanctum::actingAs($this->admin);

        $this->addLine(['log_type' => 'loot', 'log_action' => 'loot', 'details' => [
            'gold_delta' => 50,
            'loot' => [['name' => 'Potion of Healing', 'quantity' => 2]],
        ]]);
        $this->addLine(['log_type' => 'loot', 'log_action' => 'loot', 'details' => [
            'loot' => [['name' => 'potion of healing']], // no quantity = 1, same item
        ]]);
        $this->addLine(['log_type' => 'general', 'log_action' => 'purchased', 'details' => ['gold_delta' => -30]]);

        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")
            ->assertOk()
            ->assertJsonPath('data.session_gold', 20)
            ->assertJsonPath('data.party_gold', 20)
            ->assertJsonPath('data.loot', [['name' => 'Potion of Healing', 'quantity' => 3]]);
    }

    public function test_party_gold_carries_over_from_earlier_sessions(): void
    {
        Sanctum::actingAs($this->admin);
        $this->addLine(['details' => ['gold_delta' => 25]]); // session 1 ends with 25

        // Nothing stored: session 2 starts with session 1's gold because it's computed.
        $second = $this->postJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions", [
            'title' => 'The Road North',
            'session_date' => now()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.session_number', 2)
            ->assertJsonPath('data.session_gold', 0)
            ->assertJsonPath('data.party_gold', 25)
            ->json('data.session_id');

        $this->postJson("/api/v1/game-sessions/{$second}/events", [
            'log_type' => 'general', 'log_action' => 'purchased', 'details' => ['gold_delta' => -10],
        ])->assertCreated();

        $this->getJson("/api/v1/game-sessions/{$second}")
            ->assertJsonPath('data.session_gold', -10)
            ->assertJsonPath('data.party_gold', 15);

        // The list computes the same running totals (newest first).
        $this->getJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions")
            ->assertJsonPath('data.0.party_gold', 15)
            ->assertJsonPath('data.1.party_gold', 25);
    }

    /**
     * What the web "New Session" form sends: number (optional), title, real-world location,
     * notes and today's date, then the Forgotten Realms location through the locations endpoint.
     */
    public function test_the_new_session_form_fields_are_stored(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions", [
            'session_number' => 7,
            'title' => 'The Road North',
            'real_world_location' => "Lea's place",
            'notes' => 'Bring snacks.',
            'session_date' => now()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('data.session_number', 7)
            ->json('data.session_id');

        $this->assertDatabaseHas('game_sessions', [
            'session_id' => $id,
            'title' => 'The Road North',
            'real_world_location' => "Lea's place",
            'notes' => 'Bring snacks.',
        ]);

        $this->postJson("/api/v1/game-sessions/{$id}/locations", ['name' => 'Waterdeep'])->assertCreated();

        $this->getJson("/api/v1/game-sessions/{$id}")
            ->assertJsonPath('data.in_game_location.0.name', 'Waterdeep');

        // A number that's already taken is refused with a field error the form can show.
        $this->postJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions", [
            'session_number' => 7,
            'session_date' => now()->toDateString(),
        ])->assertUnprocessable()->assertJsonValidationErrors('session_number');
    }

    public function test_the_dm_can_write_but_cannot_delete_the_session(): void
    {
        Sanctum::actingAs($this->dm);

        $this->addLine();
        $this->deleteJson("/api/v1/game-sessions/{$this->session->session_id}")->assertForbidden();
    }

    public function test_admin_can_delete_the_session(): void
    {
        Sanctum::actingAs($this->admin);

        $this->deleteJson("/api/v1/game-sessions/{$this->session->session_id}")->assertNoContent();
    }

    public function test_a_plain_player_can_read_but_not_write(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->addLine();

        Sanctum::actingAs($this->player);

        $this->getJson($this->eventsUrl())->assertOk();
        $this->getJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions")->assertOk();
        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")->assertOk();

        $this->postJson($this->eventsUrl(), ['log_type' => 'general', 'log_action' => 'x'])->assertForbidden();
        $this->patchJson("{$this->eventsUrl()}/{$id}", ['note' => 'x'])->assertForbidden();
        $this->deleteJson("{$this->eventsUrl()}/{$id}")->assertForbidden();
        $this->putJson("{$this->eventsUrl()}/order", ['ids' => [$id]])->assertForbidden();
        $this->postJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions", [
            'session_date' => now()->toDateString(),
        ])->assertForbidden();
    }

    // ---- Rolls, spells, group saves ------------------------------------------------------

    public function test_it_keeps_the_details_of_rolls_and_spells_and_drops_the_rest(): void
    {
        Sanctum::actingAs($this->admin);
        $details = [
            'roll' => ['die' => 'd20', 'modifier' => 5, 'total' => 25, 'dc' => 15, 'success' => true],
            'spell' => ['name' => 'Bless', 'level' => 1, 'ritual' => false, 'concentration' => true, 'rounds' => 10, 'effect' => 'buff'],
            'save' => ['ability' => 'dex', 'dc' => 15, 'success' => false],
            'weapon' => 'Longsword +1', 'critical' => true, 'healing' => 8,
            'damage' => 14, 'damage_roll' => ['dice' => '2d8', 'result' => 10, 'modifier' => 4, 'type' => 'slashing'],
        ];
        $id = $this->addLine(['details' => [...$details, 'junk' => 1, 'spell' => [...$details['spell'], 'junk' => 1]]]);

        // assertEquals: jsonb doesn't keep the order of the keys.
        $this->assertEquals($details, GameSessionEvent::findOrFail($id)->details);

        $bad = fn (array $details) => $this->postJson($this->eventsUrl(), ['log_type' => 'combat', 'log_action' => 'cast_spell', 'details' => $details])->assertUnprocessable();
        $bad(['spell' => ['name' => 'Bless', 'effect' => 'explode']]);
        $bad(['save' => ['ability' => 'luck']]);
        $bad(['healing' => -1]);
    }

    public function test_a_group_rolls_on_one_line(): void
    {
        Sanctum::actingAs($this->admin);
        $rolls = [
            ['name' => 'Thistle', 'result' => 14, 'modifier' => 3, 'total' => 17, 'success' => true],
            ['name' => 'Goblin 1', 'total' => 6, 'success' => false],
        ];
        $group = ['purpose' => 'Dexterity save', 'dc' => 15, 'on_success' => 'Half damage', 'on_fail' => '28 fire damage'];
        $id = $this->addLine(['log_action' => 'group_roll', 'details' => [
            'group' => $group, 'group_rolls' => [[...$rolls[0], 'junk' => 1], $rolls[1]],
        ]]);
        $this->assertEquals(['group' => $group, 'group_rolls' => $rolls], GameSessionEvent::findOrFail($id)->details);

        // Nobody rolled, or nobody knows what for.
        foreach ([['group' => $group], ['group' => ['dc' => 15], 'group_rolls' => $rolls]] as $details) {
            $this->postJson($this->eventsUrl(), ['log_type' => 'general', 'log_action' => 'group_roll', 'details' => $details])->assertUnprocessable();
        }
    }

    public function test_enemies_roll_initiative_too(): void
    {
        Sanctum::actingAs($this->dm);
        $rows = [['name' => 'Thistle', 'roll' => 12, 'modifier' => 3], ['name' => 'Goblin 1', 'roll' => 9, 'modifier' => 2, 'is_enemy' => true]];
        $id = $this->addLine(['log_type' => 'combat', 'log_action' => 'combat_start', 'round' => 1, 'details' => ['initiative' => $rows]]);
        $this->assertEquals($rows, GameSessionEvent::findOrFail($id)->details['initiative']);
    }

    public function test_an_outsider_can_neither_read_nor_write(): void
    {
        Sanctum::actingAs($this->outsider);

        $this->getJson($this->eventsUrl())->assertForbidden();
        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")->assertForbidden();
        $this->getJson("/api/v1/campaigns/{$this->campaign->campaign_id}/game-sessions")->assertForbidden();
        $this->postJson($this->eventsUrl(), ['log_type' => 'general', 'log_action' => 'x'])->assertForbidden();
    }

    // ---- Finish Session: status + lock --------------------------------------------------

    private function finishUrl(): string
    {
        return "/api/v1/game-sessions/{$this->session->session_id}/finish";
    }

    public function test_a_new_session_is_in_progress_and_finishing_marks_it_done(): void
    {
        Sanctum::actingAs($this->dm);

        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        // Any writer (here the DM) can finish; doing it twice is harmless.
        $this->postJson($this->finishUrl())->assertOk()->assertJsonPath('data.status', 'done');
        $this->postJson($this->finishUrl())->assertOk()->assertJsonPath('data.status', 'done');
    }

    public function test_a_player_cannot_finish_a_session(): void
    {
        Sanctum::actingAs($this->player);

        $this->postJson($this->finishUrl())->assertForbidden();
        $this->assertFalse($this->session->refresh()->isDone());
    }

    public function test_status_cannot_be_changed_through_a_normal_edit(): void
    {
        Sanctum::actingAs($this->admin);

        // status is not fillable, so it is silently ignored by PATCH.
        $this->patchJson("/api/v1/game-sessions/{$this->session->session_id}", ['status' => 'done'])->assertOk();
        $this->assertFalse($this->session->refresh()->isDone());
    }

    public function test_a_done_session_is_locked_for_the_dm(): void
    {
        Sanctum::actingAs($this->admin);
        $line = $this->addLine();
        $this->postJson($this->finishUrl())->assertOk();

        Sanctum::actingAs($this->dm);
        $sessionUrl = "/api/v1/game-sessions/{$this->session->session_id}";

        $this->postJson($this->eventsUrl(), ['log_type' => 'general', 'log_action' => 'story'])
            ->assertForbidden()
            ->assertJsonPath('message', 'This session is finished. Only a campaign admin can change it.');
        $this->patchJson("{$this->eventsUrl()}/{$line}", ['note' => 'x'])->assertForbidden();
        $this->deleteJson("{$this->eventsUrl()}/{$line}")->assertForbidden();
        $this->putJson("{$this->eventsUrl()}/order", ['ids' => [$line]])->assertForbidden();
        $this->patchJson($sessionUrl, ['title' => 'Changed'])->assertForbidden();
        $this->postJson("{$sessionUrl}/locations", ['name' => 'Waterdeep'])->assertForbidden();
        $this->postJson("{$sessionUrl}/npcs", ['name' => 'Volo'])->assertForbidden();

        // Reading still works for everyone in the campaign.
        $this->getJson($this->eventsUrl())->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_an_admin_can_still_edit_a_done_session(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson($this->finishUrl())->assertOk();

        $line = $this->addLine(['log_action' => 'story', 'note' => 'Added afterwards']);
        $this->patchJson("{$this->eventsUrl()}/{$line}", ['note' => 'Typo fixed'])->assertOk();
        $this->patchJson("/api/v1/game-sessions/{$this->session->session_id}", ['title' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.status', 'done');
    }
}
