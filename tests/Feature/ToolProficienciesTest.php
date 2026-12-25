<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\User;
use Database\Seeders\RulesCsvSeeder;
use Database\Seeders\SrdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Tools from race and class on the character sheet. Uses the real rules files, so a typo in
// tool_proficiencies.csv shows up here.
class ToolProficienciesTest extends TestCase
{
    use RefreshDatabase;

    private User $player;
    private string $campaignId;
    /** @var array<string, int> slug => item_id */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SrdSeeder::class, RulesCsvSeeder::class]);

        // The catalog normally comes from dnd:sync-rules. Kits are "gear" in 2014.
        foreach ([
            'thieves-tools' => "Thieves' Tools", 'tinkers-tools' => "Tinker's Tools", 'smiths-tools' => "Smith's Tools",
            'brewers-supplies' => "Brewer's Supplies", 'lute' => 'Lute', 'drum' => 'Drum', 'flute' => 'Flute', 'horn' => 'Horn',
            'herbalism-kit' => 'Herbalism Kit', 'rope' => 'Rope',
        ] as $slug => $name) {
            $this->items[$slug] = DndItem::create([
                'ruleset' => '2014', 'slug' => $slug, 'item_name' => $name, 'kind' => 'other',
                'category' => in_array($slug, ['herbalism-kit', 'rope']) ? 'gear' : 'tool',
            ])->item_id;
        }
        // Same slug in the other ruleset: must never show up.
        DndItem::create(['ruleset' => '2024', 'slug' => 'lute', 'item_name' => 'Lute 2024', 'kind' => 'other', 'category' => 'tool']);

        $this->player = User::factory()->create();
        Sanctum::actingAs($this->player);
        $this->campaignId = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Tools', 'description' => 'Test.'])
            ->assertCreated()->json('data.campaign_id');
    }

    private function classId(string $slug): int
    {
        return DndClass::where(['ruleset' => '2014', 'slug' => $slug])->value('class_id');
    }

    private function hero(string $race, string $class, array $multiclasses = []): Character
    {
        $hero = Character::forceCreate([
            'character_name' => 'Hero', 'user_id' => $this->player->id, 'campaign_id' => $this->campaignId,
            'race_id' => DndRace::where(['ruleset' => '2014', 'slug' => $race])->value('race_id'),
            'alignment' => 'Neutral', 'class_id' => $this->classId($class), 'level' => 5,
        ]);
        foreach ($multiclasses as $slug) {
            $hero->multiclasses()->create(['class_id' => $this->classId($slug), 'level' => 1]);
        }

        return $hero;
    }

    private function grants(Character $hero): array
    {
        return $this->getJson("/api/v1/characters/{$hero->id}")->assertOk()->json('data.tool_grants');
    }

    /** @return list<array{string, int, list<string>}> source, how many to choose, tool names */
    private function summary(array $grants): array
    {
        return array_map(fn ($g) => [$g['source'], $g['choose'], array_column($g['tools'], 'name')], $grants);
    }

    private function choose(Character $hero, array $choices)
    {
        return $this->patchJson("/api/v1/characters/{$hero->id}", ['tool_choices' => $choices]);
    }

    public function test_an_orc_paladin_gets_no_tools(): void
    {
        $this->assertSame([], $this->grants($this->hero('orc', 'paladin')));
    }

    public function test_fixed_tools_come_from_race_and_class(): void
    {
        $this->assertSame(
            [['Gnome (Rock)', 0, ["Tinker's Tools"]], ['Rogue', 0, ["Thieves' Tools"]]],
            $this->summary($this->grants($this->hero('gnome-rock', 'rogue'))),
        );
        // A kit that the 2014 catalog files under gear.
        Character::query()->delete();
        $this->assertSame([['Druid', 0, ['Herbalism Kit']]], $this->summary($this->grants($this->hero('orc', 'druid'))));
    }

    public function test_a_subrace_gets_its_parents_choice_with_only_the_allowed_tools(): void
    {
        [$grant] = $this->grants($this->hero('dwarf-hill', 'paladin'));

        // The choice belongs to the parent race. Mason's tools aren't in this test's catalog.
        $this->assertSame(['Dwarf', 1, []], $this->summary([$grant])[0]);
        $this->assertSame(["Brewer's Supplies", "Smith's Tools"], array_column($grant['options'], 'name'));
    }

    public function test_an_extra_class_gives_less_than_a_starting_class(): void
    {
        $this->assertSame([['Bard', 3, []]], $this->summary($this->grants($this->hero('orc', 'bard', ['monk', 'druid']))));
        Character::query()->delete();
        $this->assertSame(
            [['Bard', 1, []], ['Rogue', 0, ["Thieves' Tools"]]],
            $this->summary($this->grants($this->hero('orc', 'paladin', ['bard', 'rogue']))),
        );
    }

    public function test_the_player_chooses_and_changes_tools(): void
    {
        $hero = $this->hero('orc', 'bard');
        [$grant] = $this->grants($hero);
        $this->assertSame(['Drum', 'Flute', 'Horn', 'Lute'], array_column($grant['options'], 'name'));

        // Not all three yet: picking one at a time is fine.
        $pick = fn (string ...$slugs) => [['grant_id' => $grant['id'], 'item_ids' => array_map(fn ($s) => $this->items[$s], $slugs)]];
        $saved = $this->choose($hero, $pick('lute', 'drum'))->assertOk()->json('data.tool_grants');
        $this->assertSame([['Bard', 3, ['Drum', 'Lute']]], $this->summary($saved));

        $this->choose($hero, $pick('flute', 'horn', 'lute'))->assertOk();
        $this->assertSame([['Bard', 3, ['Flute', 'Horn', 'Lute']]], $this->summary($this->grants($hero)));

        $this->choose($hero, $pick())->assertOk();
        $this->assertSame([['Bard', 3, []]], $this->summary($this->grants($hero)));
    }

    public function test_wrong_choices_are_refused(): void
    {
        $hero = $this->hero('orc', 'bard');
        [$grant] = $this->grants($hero);
        $ids = fn (string ...$slugs) => array_map(fn ($s) => $this->items[$s], $slugs);

        foreach ([
            'too many' => $ids('lute', 'drum', 'flute', 'horn'),
            'not an instrument' => $ids('smiths-tools'),
            'not a tool' => $ids('rope'),
            'twice the same' => $ids('lute', 'lute'),
            'other ruleset' => [DndItem::where('item_name', 'Lute 2024')->value('item_id')],
            'unknown' => [999999],
        ] as $why => $itemIds) {
            $this->assertSame(422, $this->choose($hero, [['grant_id' => $grant['id'], 'item_ids' => $itemIds]])->status(), $why);
        }
        // A grant of a class the character doesn't have.
        $monk = DndClass::find($this->classId('monk'))->toolGrants()->value('tool_grant_id');
        $this->choose($hero, [['grant_id' => $monk, 'item_ids' => $ids('lute')]])->assertUnprocessable();
        $this->assertDatabaseCount('character_tool_choices', 0);
    }

    public function test_a_tool_the_character_already_has_cannot_be_chosen_again(): void
    {
        // Artificer: thieves' and tinker's tools, plus one artisan's tool of choice.
        $hero = $this->hero('dwarf-hill', 'artificer');
        $grants = collect($this->grants($hero));
        $dwarf = $grants->firstWhere('source', 'Dwarf')['id'];
        $artisan = $grants->first(fn ($g) => $g['source'] === 'Artificer' && $g['choose'] === 1)['id'];

        $this->choose($hero, [['grant_id' => $artisan, 'item_ids' => [$this->items['tinkers-tools']]]])->assertUnprocessable();

        $this->choose($hero, [['grant_id' => $dwarf, 'item_ids' => [$this->items['smiths-tools']]]])->assertOk();
        // Also against a choice saved earlier, not only the ones in this request.
        $this->choose($hero, [['grant_id' => $artisan, 'item_ids' => [$this->items['smiths-tools']]]])->assertUnprocessable();
        $this->choose($hero, [['grant_id' => $artisan, 'item_ids' => [$this->items['brewers-supplies']]]])->assertOk();
    }

    public function test_choices_follow_the_class_and_return_with_it(): void
    {
        $hero = $this->hero('orc', 'bard');
        $this->choose($hero, [['grant_id' => $this->grants($hero)[0]['id'], 'item_ids' => [$this->items['lute']]]])->assertOk();

        $this->patchJson("/api/v1/characters/{$hero->id}", ['class_id' => $this->classId('paladin')])->assertOk()
            ->assertJsonPath('data.tool_grants', []);
        $this->patchJson("/api/v1/characters/{$hero->id}", ['class_id' => $this->classId('bard')])->assertOk()
            ->assertJsonPath('data.tool_grants.0.tools.0.name', 'Lute');
    }

    public function test_only_the_player_chooses(): void
    {
        $hero = $this->hero('orc', 'bard');
        $grantId = $this->grants($hero)[0]['id'];
        $member = User::factory()->create();
        Campaign::findOrFail($this->campaignId)->addMember($member);

        Sanctum::actingAs($member);
        $this->assertCount(1, $this->grants($hero)); // may look
        $this->choose($hero, [['grant_id' => $grantId, 'item_ids' => [$this->items['lute']]]])->assertForbidden();
    }

    public function test_fixed_tools_still_show_before_the_catalog_is_synced(): void
    {
        DndItem::query()->delete();

        $this->assertSame([['Rogue', 0, ['Thieves Tools']]], $this->summary($this->grants($this->hero('orc', 'rogue'))));
    }
}
