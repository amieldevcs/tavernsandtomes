<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ItemCategory;
use App\Enums\ItemKind;
use App\Models\Rules\DndDamageType;
use App\Models\Rules\DndItem;
use App\Services\Dnd\ItemCorrections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

// dnd:sync-rules --only=weapon-properties --only=items, with the API faked. The fake items copy the
// API's real shapes, including how differently 2014 and 2024 write the same thing.
class SyncItemsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://www.dnd5eapi.co/api';

    private ItemCorrections $corrections;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.dnd.root_url' => self::API]);
        Http::preventStrayRequests();

        foreach (['2014', '2024'] as $ruleset) {
            foreach (['slashing', 'piercing'] as $slug) {
                DndDamageType::create(['ruleset' => $ruleset, 'slug' => $slug, 'damage_type_name' => ucfirst($slug)]);
            }
        }

        // Our own small items.csv, so these tests don't depend on what's in the real one.
        $this->corrections = new ItemCorrections;
        $this->csv("slug,name_pattern\nvicious-weapon,Vicious {item}\n");
        $this->app->instance(ItemCorrections::class, $this->corrections);

        $this->fakeApi('2014', [
            'weapon-properties' => [
                ['index' => 'versatile', 'name' => 'Versatile', 'desc' => ['One or two hands.']],
                ['index' => 'monk', 'name' => 'Monk', 'desc' => ['Monks can use this.']],
            ],
            'equipment' => [
                $this->weapon('battleaxe', 'Battleaxe', 'martial', 'melee', 'slashing') + [
                    'two_handed_damage' => ['damage_dice' => '1d10'], 'properties' => [['index' => 'versatile'], ['index' => 'monk']],
                    'cost' => ['quantity' => 10, 'unit' => 'gp'], 'weight' => 4,
                ],
                $this->weapon('longsword', 'Longsword', 'martial', 'melee', 'slashing'),
                $this->weapon('rapier', 'Rapier', 'martial', 'melee', 'piercing'),
                ['throw_range' => ['normal' => 20, 'long' => 60]] + $this->weapon('dagger', 'Dagger', 'simple', 'melee', 'piercing'),
                ['range' => ['normal' => 80, 'long' => 320]] + $this->weapon('crossbow-light', 'Crossbow, light', 'simple', 'ranged', 'piercing'),
                $this->armor('hide-armor', 'medium-armor', ['base' => 12, 'dex_bonus' => true, 'max_bonus' => 2]),
                $this->armor('leather-armor', 'light-armor', ['base' => 11, 'dex_bonus' => true]),
                $this->armor('half-plate-armor', 'medium-armor', ['base' => 15, 'dex_bonus' => true, 'max_bonus' => 2]),
                ['str_minimum' => 15, 'stealth_disadvantage' => true] + $this->armor('plate-armor', 'heavy-armor', ['base' => 18, 'dex_bonus' => false]),
                $this->armor('shield', 'shields', ['base' => 2, 'dex_bonus' => false]),
                ['index' => 'cart', 'name' => 'Cart', 'equipment_categories' => [['index' => 'mounts-and-vehicles']]],
            ],
            'magic-items' => [
                $this->magic('vicious-weapon', 'Vicious Weapon', 'Rare', 'Weapon (any), rare'),
                $this->magic('sword-of-sharpness', 'Sword of Sharpness', 'Very Rare', 'Weapon (any sword that deals slashing damage), very rare (requires attunement)'),
                $this->magic('holy-avenger', 'Holy Avenger', 'Legendary', 'Weapon (any sword), legendary (requires attunement by a paladin)'),
                $this->magic('dwarven-plate', 'Dwarven Plate', 'Very Rare', 'Armor (plate), very rare') + ['image' => '/api/images/magic-items/dwarven-plate.png'],
                $this->magic('adamantine-armor', 'Adamantine Armor', 'Uncommon', 'Armor (medium or heavy, but not hide), uncommon'),
                $this->magic('cloak-of-protection', 'Cloak of Protection', 'Uncommon', 'Wondrous item, uncommon (requires attunement)') + ['image' => '/api/images/magic-items/broken.png'],
                $this->magic('bag-of-holding', 'Bag of Holding', 'Uncommon', 'Wondrous item, uncommon'),
                $this->magic('weapon-1', 'Weapon, +1', 'Uncommon', 'Weapon (any), uncommon'),
                ['variants' => [['index' => 'potion-of-healing-common']]] + $this->magic('potion-of-healing', 'Potion of Healing', 'Varies', 'Potion, varies'),
                $this->magic('potion-of-healing-common', 'Potion of Healing', 'Common', 'Potion, common'),
            ],
        ]);
        $this->fakeApi('2024', [
            'weapon-properties' => [['index' => 'versatile', 'name' => 'Versatile', 'description' => 'One or two hands.']],
            'weapon-mastery-properties' => [['index' => 'topple', 'name' => 'Topple', 'description' => 'Knock it prone.']],
            'equipment' => [
                $this->weapon('battleaxe', 'Battleaxe', 'martial', 'melee', 'slashing') + ['properties' => [['index' => 'versatile']], 'mastery' => ['index' => 'topple']],
                ['notes' => ['Two-handed unless mounted']] + $this->weapon('lance', 'Lance', 'martial', 'melee', 'piercing'),
                $this->armor('shield', 'shields', ['base' => 2, 'dex_bonus' => false]),
                $this->armor('half-plate-armor', 'medium-armor', ['base' => 15, 'dex_bonus' => true, 'max_bonus' => 2]),
                $this->armor('plate-armor', 'heavy-armor', ['base' => 18, 'dex_bonus' => false, 'max_bonus' => 0]),
            ],
            'magic-items' => [
                ['attunement' => false] + $this->magic('vicious-weapon', 'Vicious Weapon', 'Rare', 'Weapon (Any Simple or Martial)'),
                ['attunement' => false] + $this->magic('dwarven-plate', 'Dwarven Plate', 'Very Rare', 'Armor (Half Plate Armor or Plate Armor)'),
                ['attunement' => true, 'limited-to' => 'Paladin'] + $this->magic('berserker-axe', 'Berserker Axe', 'Rare', 'Weapon (Battleaxe, Greataxe, or Halberd)'),
                // Same slug as the normal shield: must not overwrite it.
                ['attunement' => false] + $this->magic('shield', 'Shield', 'Uncommon (+1), Rare (+2), or Very Rare (+3)', 'Armor (Shield)'),
            ],
        ]);
        Http::fake([
            self::API.'/images/magic-items/dwarven-plate.png' => Http::response(),
            '*' => Http::response(null, 403), // what the API answers for a picture it doesn't have
        ]);
    }

    // ---------------------------------------------------------------- the API's shapes

    private function fakeApi(string $ruleset, array $endpoints): void
    {
        foreach ($endpoints as $endpoint => $items) {
            $fakes = [self::API."/{$ruleset}/{$endpoint}" => Http::response(['results' => $items])];
            foreach ($items as $item) {
                $fakes[self::API."/{$ruleset}/{$endpoint}/{$item['index']}"] = Http::response($item);
            }
            Http::fake($fakes);
        }
    }

    private function weapon(string $slug, string $name, string $class, string $range, string $damage): array
    {
        return [
            'index' => $slug, 'name' => $name,
            'equipment_categories' => [['index' => 'weapon'], ['index' => "{$class}-weapons"], ['index' => "{$range}-weapons"]],
            'damage' => ['damage_dice' => '1d8', 'damage_type' => ['index' => $damage]],
            'range' => ['normal' => 5],
        ];
    }

    private function armor(string $slug, string $category, array $ac): array
    {
        return [
            'index' => $slug, 'name' => ucwords(str_replace('-', ' ', $slug)),
            'equipment_categories' => [['index' => 'armor'], ['index' => $category]],
            'armor_class' => $ac, 'str_minimum' => 0, 'stealth_disadvantage' => false,
        ];
    }

    private function magic(string $slug, string $name, string $rarity, string $typeLine): array
    {
        return ['index' => $slug, 'name' => $name, 'rarity' => ['name' => $rarity], 'variants' => [], 'desc' => [$typeLine, 'It is magical.']];
    }

    private function csv(string $content): void
    {
        $this->corrections->path = tempnam(sys_get_temp_dir(), 'items');
        file_put_contents($this->corrections->path, $content);
    }

    private function sync(): void
    {
        $this->artisan('dnd:sync-rules', ['--only' => ['weapon-properties', 'items']])->assertSuccessful();
    }

    private function item(string $slug, string $ruleset = '2014'): DndItem
    {
        return DndItem::where(['ruleset' => $ruleset, 'slug' => $slug])->firstOrFail();
    }

    private function bases(string $slug, string $ruleset = '2014'): array
    {
        return $this->item($slug, $ruleset)->baseItems->pluck('slug')->sort()->values()->all();
    }

    // ---------------------------------------------------------------- tests

    public function test_it_imports_weapons_with_their_numbers_and_properties(): void
    {
        $this->sync();

        $axe = $this->item('battleaxe');
        $this->assertSame(ItemKind::Weapon, $axe->kind);
        $this->assertFalse($axe->is_magical);
        $this->assertNull($axe->rarity);
        $this->assertSame(1000, $axe->cost_cp); // 10 gp
        $this->assertSame(['martial', 'melee', '1d8', '1d10', 5], array_values($axe->weaponStats->only(
            ['weapon_class', 'range_type', 'damage_dice', 'two_handed_damage_dice', 'range_normal']
        )));
        $this->assertSame('slashing', $axe->weaponStats->damageType->slug);
        // The API's "Monk" isn't a property in the rules.
        $this->assertSame(['versatile'], $axe->weaponProperties->pluck('slug')->all());

        $this->assertSame(60, $this->item('dagger')->weaponStats->throw_range_long);
        $this->assertSame('Light Crossbow', $this->item('crossbow-light')->item_name);

        // 2024: the mastery is linked too, and notes end up in the description.
        $this->assertEqualsCanonicalizing(['versatile', 'topple'], $this->item('battleaxe', '2024')->weaponProperties->pluck('slug')->all());
        $this->assertSame('Two-handed unless mounted', $this->item('lance', '2024')->description);
    }

    public function test_it_imports_armor_and_leaves_out_vehicles(): void
    {
        $this->sync();

        $plate = $this->item('plate-armor');
        $this->assertSame(ItemCategory::HeavyArmor, $plate->category);
        $this->assertSame([18, 0, 15, true], array_values($plate->armorStats->only(['base_ac', 'max_dex_bonus', 'strength_required', 'stealth_disadvantage'])));
        $this->assertSame(2, $this->item('hide-armor')->armorStats->max_dex_bonus);
        $this->assertNull($this->item('leather-armor')->armorStats->max_dex_bonus); // all of it

        $this->assertDatabaseMissing('dnd_items', ['slug' => 'cart']);
    }

    public function test_magic_types_know_which_items_they_fit(): void
    {
        $this->sync();

        $this->assertSame(['battleaxe', 'crossbow-light', 'dagger', 'longsword', 'rapier'], $this->bases('vicious-weapon'));
        $this->assertSame(['longsword', 'rapier'], $this->bases('holy-avenger'));
        $this->assertSame(['longsword'], $this->bases('sword-of-sharpness')); // a rapier pierces
        $this->assertSame(['plate-armor'], $this->bases('dwarven-plate')); // not half plate
        $this->assertSame(['half-plate-armor', 'plate-armor'], $this->bases('adamantine-armor')); // not hide

        // 2024 lists names; greataxe and halberd aren't in this fake.
        $this->assertSame(['battleaxe'], $this->bases('berserker-axe', '2024'));
        $this->assertSame(['half-plate-armor', 'plate-armor'], $this->bases('dwarven-plate', '2024'));

        // The other way round, for the picker.
        $this->assertSame(['vicious-weapon'], $this->item('battleaxe')->magicTypes->pluck('slug')->all());
    }

    public function test_it_reads_rarity_attunement_kind_and_description(): void
    {
        $this->sync();

        $avenger = $this->item('holy-avenger');
        $this->assertSame('legendary', $avenger->rarity);
        $this->assertTrue($avenger->requires_attunement);
        $this->assertSame('a paladin', $avenger->attunement_by);
        $this->assertSame('It is magical.', $avenger->description); // without the type line
        $this->assertSame('very_rare', $this->item('dwarven-plate')->rarity);
        $this->assertSame('Paladin', $this->item('berserker-axe', '2024')->attunement_by);

        // Worn or not, though the API calls both "wondrous item".
        $this->assertSame(ItemKind::Accessory, $this->item('cloak-of-protection')->kind);
        $this->assertSame(ItemKind::Other, $this->item('bag-of-holding')->kind);
    }

    public function test_plus_items_and_headings_are_left_out(): void
    {
        $this->sync();

        $this->assertDatabaseMissing('dnd_items', ['slug' => 'weapon-1']);
        $this->assertDatabaseMissing('dnd_items', ['slug' => 'potion-of-healing']);
        $this->assertDatabaseHas('dnd_items', ['slug' => 'potion-of-healing-common', 'rarity' => 'common']);
        // The magic "shield" of 2024 did not replace the normal one.
        $this->assertFalse($this->item('shield', '2024')->is_magical);
    }

    public function test_only_pictures_that_load_are_saved(): void
    {
        $this->sync();

        $this->assertSame(self::API.'/images/magic-items/dwarven-plate.png', $this->item('dwarven-plate')->image_url);
        $this->assertNull($this->item('cloak-of-protection')->image_url);
    }

    public function test_our_csv_wins_from_the_api_and_survives_a_second_import(): void
    {
        $this->csv(<<<'CSV'
            ruleset,slug,kind,category,name_pattern,description,bonuses
            ,vicious-weapon,,,Vicious {item},,
            2014,vicious-weapon,,,,Adds 7 damage.,
            2014,hide-armor,,light-armor,,,
            ,dwarven-plate,,,Dwarven {item},,"[{""target"":""ac"",""type"":""add"",""value"":2}]"
            2014,bag-of-holding,accessory,,,,
            CSV);

        $this->sync();
        $count = DndItem::count();
        $this->sync();

        $this->assertSame($count, DndItem::count());
        $this->assertSame('Adds 7 damage.', $this->item('vicious-weapon')->description);
        $this->assertSame('It is magical.', $this->item('vicious-weapon', '2024')->description);
        $this->assertSame('Vicious {item}', $this->item('vicious-weapon')->name_pattern); // both rulesets
        $this->assertSame('Vicious {item}', $this->item('vicious-weapon', '2024')->name_pattern);
        $this->assertSame([['target' => 'ac', 'type' => 'add', 'value' => 2]], $this->item('dwarven-plate')->bonuses);
        // One base in 2014, so it keeps its own name; two in 2024.
        $this->assertNull($this->item('dwarven-plate')->name_pattern);
        $this->assertSame('Dwarven {item}', $this->item('dwarven-plate', '2024')->name_pattern);
        $this->assertSame(ItemKind::Accessory, $this->item('bag-of-holding')->kind);
        $this->assertSame(ItemCategory::LightArmor, $this->item('hide-armor')->category);
    }

    public function test_an_unknown_slug_warns_and_a_bad_row_stops(): void
    {
        $this->csv("ruleset,slug,description\n2014,batleaxe,An axe.\n");
        $this->artisan('dnd:sync-rules', ['--only' => ['items'], '--ruleset' => ['2014']])
            ->expectsOutputToContain('items.csv line 2: no 2014 item "batleaxe"')
            ->assertSuccessful();

        $this->csv("slug,name_pattern\nvicious-weapon,Vicious\n");
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('items.csv line 2');
        $this->corrections->apply('2014');
    }

    public function test_a_combined_item_is_split_into_its_own_items(): void
    {
        $this->csv(<<<'CSV'
            ruleset,slug,split_from,item_name,rarity,description,bonuses
            2014,cloak-of-ac,cloak-of-protection,Cloak of AC,rare,Only AC.,"[{""target"":""ac"",""type"":""add"",""value"":1}]"
            2014,cloak-of-saves,cloak-of-protection,Cloak of Saves,legendary,Only saves.,
            CSV);

        $this->sync();
        $id = $this->item('cloak-of-ac')->item_id;
        $this->sync();

        $cloak = $this->item('cloak-of-ac');
        $this->assertSame($id, $cloak->item_id); // updated, so whoever owns one keeps it
        $this->assertSame(['Cloak of AC', 'rare', 'Only AC.'], array_values($cloak->only(['item_name', 'rarity', 'description'])));
        // Taken over from the combined item.
        $this->assertSame(ItemKind::Accessory, $cloak->kind);
        $this->assertTrue($cloak->is_magical && $cloak->requires_attunement);
        $this->assertDatabaseHas('dnd_items', ['slug' => 'cloak-of-saves']);
        $this->assertDatabaseMissing('dnd_items', ['slug' => 'cloak-of-protection']);
    }

    public function test_a_misspelled_bonus_stops_the_import(): void
    {
        foreach ([
            '{""target"":""saves"",""type"":""add"",""value"":1}',
            '{""target"":""ac"",""type"":""plus"",""value"":1}',
            '{""target"":""ac"",""type"":""add"",""value"":1,""when"":[""no_armour""]}',
            '{""target"":""ac"",""type"":""add"",""value"":1,""maximum"":20}',
        ] as $bonus) {
            $this->csv("slug,bonuses\nvicious-weapon,\"[{$bonus}]\"\n");
            try {
                $this->corrections->apply('2014');
                $this->fail("Accepted {$bonus}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('items.csv line 2', $e->getMessage());
            }
        }
    }
}
