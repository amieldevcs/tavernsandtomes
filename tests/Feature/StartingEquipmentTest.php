<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndEquipmentPack;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndStartingEquipment;
use App\Models\User;
use Database\Seeders\RulesCsvSeeder;
use Database\Seeders\SrdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Starting items and what happens with them afterwards. Uses the real rules files; the catalog
// normally comes from dnd:sync-rules, so the items they name are made here.
class StartingEquipmentTest extends TestCase
{
    use RefreshDatabase;

    private User $player;
    private string $campaignId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SrdSeeder::class, RulesCsvSeeder::class]);

        $weapons = [
            'mace' => ['simple', 'melee'], 'dagger' => ['simple', 'melee'], 'javelin' => ['simple', 'melee'],
            'crossbow-light' => ['simple', 'ranged'], 'warhammer' => ['martial', 'melee'], 'longsword' => ['martial', 'melee'],
            'longbow' => ['martial', 'ranged'],
        ];
        $armor = ['scale-mail' => ['medium-armor', 14], 'leather-armor' => ['light-armor', 11], 'chain-mail' => ['heavy-armor', 16], 'shield' => ['shield', 2]];
        foreach (['2014', '2024'] as $ruleset) {
            // Everything else the rules files name is plain gear here.
            $gear = DndStartingEquipment::whereIn('class_id', DndClass::where('ruleset', $ruleset)->pluck('class_id'))->pluck('items')
                ->concat(DndEquipmentPack::where('ruleset', $ruleset)->pluck('items'))->flatten()
                ->map(fn (string $e) => explode('*', $e)[0])->unique()
                ->reject(fn (string $s) => str_starts_with($s, 'pick:') || str_ends_with($s, '-pack'))
                ->concat(['amulet', 'emblem', ...array_keys($weapons)])->unique();
            foreach ($gear as $slug) {
                $kind = isset($weapons[$slug]) ? 'weapon' : (isset($armor[$slug]) ? 'armor' : 'other');
                $item = DndItem::create([
                    'ruleset' => $ruleset, 'slug' => $slug, 'item_name' => $slug, 'kind' => $kind,
                    'category' => $kind === 'weapon' ? 'weapon' : ($armor[$slug][0] ?? 'gear'),
                ]);
                if ($kind === 'weapon') {
                    $item->weaponStats()->create(['weapon_class' => $weapons[$slug][0], 'range_type' => $weapons[$slug][1], 'damage_dice' => '1d8']);
                } elseif ($kind === 'armor') {
                    $item->armorStats()->create(['base_ac' => $armor[$slug][1]]);
                }
            }
        }

        $this->player = User::factory()->create();
        Sanctum::actingAs($this->player);
        $this->campaignId = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Gear', 'description' => 'Test.'])
            ->assertCreated()->json('data.campaign_id');
    }

    private function item(string $slug, string $ruleset = '2014'): int
    {
        return DndItem::where(['ruleset' => $ruleset, 'slug' => $slug])->firstOrFail()->item_id;
    }

    private function classId(string $slug, string $ruleset = '2014'): int
    {
        return DndClass::where(['ruleset' => $ruleset, 'slug' => $slug])->value('class_id');
    }

    private function raceId(string $slug): int
    {
        return DndRace::where(['ruleset' => '2014', 'slug' => $slug])->value('race_id');
    }

    private function create(string $race, string $class, ?array $chosen)
    {
        return $this->postJson("/api/v1/campaigns/{$this->campaignId}/characters", [
            'character_name' => 'Hero', 'race_id' => $this->raceId($race), 'class_id' => $this->classId($class), 'alignment' => 'Neutral',
            'strength' => 10, 'dexterity' => 10, 'constitution' => 10, 'intelligence' => 10, 'wisdom' => 10, 'charisma' => 10,
            'starting_equipment' => $chosen,
        ]);
    }

    private function cleric(string $weapon = 'a', string $armor = 'a'): array
    {
        return [
            ['choice' => 1, 'option' => $weapon], ['choice' => 2, 'option' => $armor],
            ['choice' => 3, 'option' => 'b', 'picks' => [$this->item('dagger')]],
            ['choice' => 4, 'option' => 'a'], ['choice' => 5, 'option' => 'a', 'picks' => [$this->item('amulet')]],
        ];
    }

    private function paladin(): array
    {
        return [
            ['choice' => 1, 'option' => 'b', 'picks' => [$this->item('longsword'), $this->item('longsword')]],
            ['choice' => 2, 'option' => 'a'], ['choice' => 3, 'option' => 'b'],
            ['choice' => 4, 'option' => 'a', 'picks' => [$this->item('emblem')]],
        ];
    }

    /** @return array<string, int> name => quantity */
    private function owned(): array
    {
        return Character::firstOrFail()->items()->with('item')->get()->pluck('quantity', 'item.item_name')->all();
    }

    public function test_every_class_has_starting_equipment(): void
    {
        $this->assertSame([], DndClass::whereNotIn('class_id', DndStartingEquipment::pluck('class_id'))->pluck('slug')->all());
    }

    public function test_the_options_follow_race_proficiency(): void
    {
        $warhammer = fn (string $race) => $this->getJson('/api/v1/rules/starting-equipment?'.http_build_query([
            'class_id' => $this->classId('cleric'), 'race_id' => $this->raceId($race),
        ]))->assertOk()->json('data.0.options.1');

        $this->assertSame('warhammer', $warhammer('orc')['items'][0]['name']);
        $this->assertFalse($warhammer('orc')['allowed']);
        $this->assertTrue($warhammer('dwarf-hill')['allowed']);
    }

    public function test_a_character_is_created_with_the_chosen_items(): void
    {
        $this->create('orc', 'cleric', $this->cleric())->assertCreated();

        $owned = $this->owned();
        $this->assertSame([1, 1, 1, 1, 1], [$owned['mace'], $owned['scale-mail'], $owned['dagger'], $owned['shield'], $owned['amulet']]);
        $this->assertSame(10, $owned['candle']); // the pack is unpacked
        $this->assertArrayNotHasKey('priests-pack', $owned);
    }

    public function test_the_same_item_twice_is_one_row(): void
    {
        $this->create('orc', 'paladin', $this->paladin())->assertCreated();

        $this->assertSame(2, $this->owned()['longsword']);
        $this->assertSame(5, $this->owned()['javelin']);
    }

    public function test_wrong_choices_save_nothing(): void
    {
        $noPick = $this->cleric();
        unset($noPick[2]['picks']);
        $wrongPick = $this->cleric();
        $wrongPick[2]['picks'] = [$this->item('longsword')]; // martial, asked for simple
        $otherRuleset = $this->cleric();
        $otherRuleset[2]['picks'] = [$this->item('dagger', '2024')];

        foreach ([
            'warhammer without proficiency' => $this->cleric(weapon: 'b'),
            'heavy armor without proficiency' => $this->cleric(armor: 'c'),
            'a choice left out' => array_slice($this->cleric(), 1),
            'unknown option' => $this->cleric(weapon: 'z'),
            'unknown choice' => [...$this->cleric(), ['choice' => 9, 'option' => 'a']],
            'pick missing' => $noPick,
            'pick from the wrong list' => $wrongPick,
            'pick from the other ruleset' => $otherRuleset,
        ] as $why => $chosen) {
            $response = $this->create('orc', 'cleric', $chosen);
            $this->assertSame(422, $response->status(), $why);
            $response->assertJsonValidationErrors('starting_equipment');
        }
        $this->assertDatabaseCount('characters', 0);
        $this->assertDatabaseCount('character_items', 0);

        $this->create('dwarf-hill', 'cleric', $this->cleric(weapon: 'b'))->assertCreated();
        $this->assertArrayHasKey('warhammer', $this->owned());
    }

    public function test_a_pack_can_be_changed(): void
    {
        $chosen = $this->cleric();
        $chosen[3]['packs'] = [['slug' => 'priests-pack', 'items' => [
            ['id' => $this->item('candle'), 'quantity' => 3],
            ['id' => $this->item('dagger'), 'quantity' => 2], // not in the standard pack
        ]]];
        $this->create('orc', 'cleric', $chosen)->assertCreated();

        $owned = $this->owned();
        $this->assertSame(3, $owned['candle']);
        $this->assertSame(3, $owned['dagger']); // added to the one picked as a weapon
        $this->assertArrayNotHasKey('blanket', $owned);
    }

    public function test_a_pack_can_be_emptied(): void
    {
        $chosen = $this->cleric();
        $chosen[3]['packs'] = [['slug' => 'priests-pack']];
        $this->create('orc', 'cleric', $chosen)->assertCreated();

        $this->assertArrayNotHasKey('candle', $this->owned());
        $this->assertArrayHasKey('mace', $this->owned());
    }

    public function test_wrong_pack_changes_are_refused(): void
    {
        $magic = DndItem::create(['ruleset' => '2014', 'slug' => 'ring', 'item_name' => 'Ring', 'kind' => 'accessory', 'category' => 'ring', 'is_magical' => true]);
        $line = fn (int $id, int $quantity = 1) => [['slug' => 'priests-pack', 'items' => [['id' => $id, 'quantity' => $quantity]]]];

        foreach ([
            'a pack that was not chosen' => [['slug' => 'explorers-pack', 'items' => []]],
            'magic item' => $line($magic->item_id),
            'other ruleset' => $line($this->item('candle', '2024')),
            'none of an item' => $line($this->item('candle'), 0),
            'far too many' => $line($this->item('candle'), 1000),
        ] as $why => $packs) {
            $chosen = $this->cleric();
            $chosen[3]['packs'] = $packs;
            $this->assertSame(422, $this->create('orc', 'cleric', $chosen)->status(), $why);
        }
        $this->assertDatabaseCount('characters', 0);
    }

    public function test_items_can_be_chosen_later_but_only_once(): void
    {
        $id = $this->create('orc', 'paladin', null)->assertCreated()->json('data.id');
        $url = "/api/v1/characters/{$id}/starting-equipment";

        $names = $this->postJson($url, ['starting_equipment' => $this->paladin()])->assertOk()->json('data.items.*.name');
        $this->assertContains('chain-mail', $names);
        $this->postJson($url, ['starting_equipment' => $this->paladin()])->assertUnprocessable();
        $this->assertSame(2, $this->owned()['longsword']);
    }

    public function test_2024_classes_can_take_gold(): void
    {
        $id = $this->create('orc', 'paladin', null)->json('data.id');
        Character::find($id)->update(['class_id' => $this->classId('wizard', '2024')]);

        $this->postJson("/api/v1/characters/{$id}/starting-equipment", ['starting_equipment' => [['choice' => 1, 'option' => 'b']]])
            ->assertOk()->assertJsonPath('data.gold', 55)->assertJsonPath('data.items', []);
        // Only gold also counts as chosen.
        $this->postJson("/api/v1/characters/{$id}/starting-equipment", ['starting_equipment' => [['choice' => 1, 'option' => 'a']]])
            ->assertUnprocessable();
    }

    public function test_one_armor_and_one_shield_are_worn_at_a_time(): void
    {
        $id = $this->create('orc', 'cleric', $this->cleric())->json('data.id');
        $hero = Character::find($id);
        $hero->items()->create(['item_id' => $this->item('chain-mail')]);
        $row = fn (string $slug) => $hero->items()->where('item_id', $this->item($slug))->value('id');
        $equip = fn (string $slug, bool $on = true) => $this->patchJson("/api/v1/characters/{$id}/items/{$row($slug)}", ['is_equipped' => $on]);
        $worn = fn ($response) => collect($response->assertOk()->json('data.items'))->where('is_equipped', true)->pluck('name')->all();

        $equip('scale-mail');
        $equip('shield');
        $equip('mace');
        $response = $equip('chain-mail');
        $this->assertSame(['chain-mail', 'mace', 'shield'], $worn($response));
        // Allowed, but the sheet knows it's not proficient.
        $this->assertFalse(collect($response->json('data.items'))->firstWhere('name', 'chain-mail')['is_proficient']);

        $this->assertSame(['mace', 'shield'], $worn($equip('chain-mail', false)));
        $equip('candle')->assertUnprocessable();
    }

    public function test_only_the_player_changes_items(): void
    {
        $id = $this->create('orc', 'cleric', $this->cleric())->json('data.id');
        $itemId = Character::find($id)->items()->value('id');
        $member = User::factory()->create();
        Campaign::findOrFail($this->campaignId)->addMember($member);

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/characters/{$id}")->assertOk();
        $this->patchJson("/api/v1/characters/{$id}/items/{$itemId}", ['is_equipped' => true])->assertForbidden();
        $this->postJson("/api/v1/characters/{$id}/starting-equipment", ['starting_equipment' => $this->cleric()])->assertForbidden();

        // An item of another character isn't found through this one.
        $other = Character::forceCreate(['character_name' => 'Other', 'user_id' => $member->id, 'race_id' => $this->raceId('orc'),
            'class_id' => $this->classId('cleric'), 'alignment' => 'Neutral']);
        $this->patchJson("/api/v1/characters/{$other->id}/items/{$itemId}", ['is_equipped' => true])->assertNotFound();
    }
}
