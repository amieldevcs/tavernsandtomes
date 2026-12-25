<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// The campaign page's party: the guild (name + emblem) and what the character cards show.
class CampaignPartyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $player;
    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->admin = User::factory()->create();
        $this->player = User::factory()->create();

        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'Test.'])
            ->assertCreated()->json('data.campaign_id');
        $this->campaign = Campaign::findOrFail($id);
        $this->campaign->addMember($this->player);
    }

    private function url(string $suffix): string
    {
        return "/api/v1/campaigns/{$this->campaign->campaign_id}/{$suffix}";
    }

    // A real 1x1 PNG, so the test doesn't need PHP's GD extension.
    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('emblem.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
    }

    private function heroOf(User $user, array $attributes = []): Character
    {
        return Character::forceCreate([
            'character_name' => 'Elowen',
            'user_id' => $user->id,
            'campaign_id' => $this->campaign->campaign_id,
            'race_id' => DndRace::factory()->create(['race_name' => 'Elf (Wood)'])->race_id,
            'class_id' => DndClass::factory()->create(['class_name' => 'Ranger', 'slug' => 'ranger', 'hit_die' => 10])->class_id,
            'alignment' => 'Chaotic Good',
            ...$attributes,
        ]);
    }

    public function test_admin_sets_replaces_and_removes_the_guild(): void
    {
        $this->post($this->url('guild'), ['guild_name' => 'Dyowa Unchained', 'guild_emblem' => $this->png()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.guild_name', 'Dyowa Unchained');
        $first = $this->campaign->fresh()->guild_emblem_path;
        Storage::disk('public')->assertExists($first);

        // No file sent: the emblem stays.
        $this->postJson($this->url('guild'), ['guild_name' => 'Renamed'])->assertOk();
        $this->assertSame($first, $this->campaign->fresh()->guild_emblem_path);

        // A new file replaces the old one, also on disk.
        $this->post($this->url('guild'), ['guild_name' => 'Renamed', 'guild_emblem' => $this->png()], ['Accept' => 'application/json'])
            ->assertOk();
        $second = $this->campaign->fresh()->guild_emblem_path;
        Storage::disk('public')->assertMissing($first)->assertExists($second);

        $this->postJson($this->url('guild'), ['guild_name' => '', 'remove_emblem' => true])
            ->assertOk()
            ->assertJsonPath('data.guild_name', null)
            ->assertJsonPath('data.guild_emblem_url', null);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_guild_can_change_after_start_by_a_story_writer_but_not_by_the_dm_a_player_or_outsider(): void
    {
        $dm = User::factory()->create();
        $this->campaign->addMember($dm);
        $this->postJson($this->url('start'), ['assigned_dungeon_master' => $dm->id])->assertOk();

        $writer = User::factory()->create();
        $this->campaign->addMember($writer);
        $this->campaign->members()->updateExistingPivot($writer->id, ['is_story_writer' => true]);
        Sanctum::actingAs($writer);
        $this->postJson($this->url('guild'), ['guild_name' => 'Named in play'])->assertOk();

        foreach ([$dm, $this->player, User::factory()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->postJson($this->url('guild'), ['guild_name' => 'Mine now'])->assertForbidden();
        }
        $this->assertSame('Named in play', $this->campaign->fresh()->guild_name);

        // Every member sees it with the campaign.
        Sanctum::actingAs($this->player);
        $this->getJson("/api/v1/campaigns/{$this->campaign->campaign_id}")->assertJsonPath('data.guild_name', 'Named in play');
    }

    public function test_the_emblem_must_be_a_safe_image(): void
    {
        $svg = UploadedFile::fake()->createWithContent('emblem.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        $this->post($this->url('guild'), ['guild_name' => 'X', 'guild_emblem' => $svg], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('guild_emblem');
    }

    public function test_members_carry_what_the_party_cards_show(): void
    {
        $hero = $this->heroOf($this->player, [
            'level' => 3, 'constitution' => 14, 'current_hit_points' => 9, 'character_image_path' => 'characters/1/art.png',
        ]);

        Sanctum::actingAs($this->player);
        $members = collect($this->getJson($this->url('members'))->assertOk()->json('data'))->keyBy('id');

        $this->assertNull($members[$this->admin->id]['character']);
        $card = $members[$this->player->id]['character'];
        $this->assertSame($hero->id, $card['id']);
        $this->assertSame(['Ranger', 'ranger', 'Elf (Wood)', 3], [$card['class_name'], $card['class_slug'], $card['race_name'], $card['level']]);
        // d10 + 2, then twice 6 + 2.
        $this->assertSame([9, 28], [$card['current_hit_points'], $card['max_hit_points']]);
        $this->assertStringEndsWith('characters/1/art.png', $card['character_image_url']);
    }

    public function test_a_multiclassed_member_shows_every_class_and_counts_each_hit_die(): void
    {
        $hero = $this->heroOf($this->player, ['level' => 5, 'constitution' => 14]);
        $wizard = DndClass::factory()->create(['class_name' => 'Wizard', 'slug' => 'wizard', 'hit_die' => 6]);
        $hero->multiclasses()->create(['class_id' => $wizard->class_id, 'level' => 2]);

        $card = collect($this->getJson($this->url('members'))->assertOk()->json('data'))
            ->firstWhere('id', $this->player->id)['character'];

        $this->assertSame('Ranger / Wizard', $card['class_name']);
        // Ranger 3: d10 + 2, then twice 6 + 2. Wizard 2: twice 4 + 2.
        $this->assertSame(40, $card['max_hit_points']);
    }

    public function test_the_party_card_shows_the_maximum_the_player_entered(): void
    {
        $this->heroOf($this->player, ['level' => 3, 'constitution' => 14, 'max_hit_points' => 33]);

        $card = collect($this->getJson($this->url('members'))->assertOk()->json('data'))
            ->firstWhere('id', $this->player->id)['character'];

        $this->assertSame([33, 33], [$card['current_hit_points'], $card['max_hit_points']]);
    }

    /** @return array<string, array{int, int, ?int, int, int}> level, constitution, recorded, current, max */
    public static function hitPoints(): array
    {
        return [
            'no damage recorded is full health' => [1, 10, null, 10, 10],
            'odd low score rounds down' => [2, 9, null, 14, 14],
            'recorded above the maximum is capped' => [1, 10, 50, 10, 10],
            'zero is zero, not full' => [1, 10, 0, 0, 10],
        ];
    }

    #[DataProvider('hitPoints')]
    public function test_hit_points(int $level, int $constitution, ?int $recorded, int $current, int $max): void
    {
        $hero = $this->heroOf($this->player, [
            'level' => $level, 'constitution' => $constitution, 'current_hit_points' => $recorded,
        ]);

        $this->assertSame([$current, $max], [$hero->currentHitPoints(), $hero->maxHitPoints()]);
    }
}
