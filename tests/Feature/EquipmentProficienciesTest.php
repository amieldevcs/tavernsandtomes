<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use App\Models\Rules\DndWeaponProperty;
use App\Models\User;
use App\Services\Dnd\EquipmentProficiencies;
use Database\Seeders\RulesCsvSeeder;
use Database\Seeders\SrdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Armor, shield and weapon proficiencies from race, class and subclass. Uses the real rules
// files, so a typo in equipment_proficiencies.csv shows up here.
class EquipmentProficienciesTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SrdSeeder::class, RulesCsvSeeder::class]);
        $this->player = User::factory()->create();
        Sanctum::actingAs($this->player);
    }

    private function classId(string $slug, string $ruleset): int
    {
        return DndClass::where(['ruleset' => $ruleset, 'slug' => $slug])->value('class_id');
    }

    /** @param array<string, int> $multiclasses slug => level */
    private function hero(string $race, string $class, ?string $subclass = null, int $level = 5, array $multiclasses = [], string $ruleset = '2014'): Character
    {
        $classId = $this->classId($class, $ruleset);
        $hero = Character::forceCreate([
            'character_name' => 'Hero', 'user_id' => $this->player->id, 'alignment' => 'Neutral',
            'race_id' => DndRace::where(['ruleset' => $ruleset, 'slug' => $race])->firstOrFail()->race_id,
            'class_id' => $classId, 'level' => $level,
            'subclass_id' => $subclass ? DndSubclass::where(['class_id' => $classId, 'slug' => $subclass])->firstOrFail()->subclass_id : null,
        ]);
        foreach ($multiclasses as $slug => $classLevel) {
            $hero->multiclasses()->create(['class_id' => $this->classId($slug, $ruleset), 'level' => $classLevel]);
        }

        return $hero;
    }

    /** @return array{armor: list<string>, weapons: list<string>} */
    private function keys(Character $hero): array
    {
        $data = $this->getJson("/api/v1/characters/{$hero->id}")->assertOk()->json('data.equipment_proficiencies');

        return ['armor' => array_column($data['armor'], 'key'), 'weapons' => array_column($data['weapons'], 'key')];
    }

    private function weapon(string $slug, string $class, array $properties = [], string $ruleset = '2014'): DndItem
    {
        $item = DndItem::create(['ruleset' => $ruleset, 'slug' => $slug, 'item_name' => ucfirst($slug), 'kind' => 'weapon', 'category' => 'weapon']);
        $item->weaponStats()->create(['weapon_class' => $class, 'range_type' => 'melee']);
        foreach ($properties as $property) {
            $item->weaponProperties()->attach(DndWeaponProperty::firstOrCreate(
                ['ruleset' => $ruleset, 'slug' => $property], ['property_name' => ucfirst($property)],
            ));
        }

        return $item;
    }

    public function test_every_class_has_a_starting_row(): void
    {
        $without = DndClass::whereDoesntHave('equipmentGrants', fn ($q) => $q->whereIn('applies_to', ['always', 'starting']))->pluck('slug');

        $this->assertSame([], $without->all());
    }

    public function test_the_class_decides_armor_shields_and_weapons(): void
    {
        $this->assertSame(
            ['armor' => ['light-armor', 'medium-armor', 'heavy-armor', 'shield'], 'weapons' => ['simple', 'martial']],
            $this->keys($this->hero('orc', 'fighter')),
        );
        $this->assertSame(
            ['armor' => [], 'weapons' => ['dagger', 'dart', 'crossbow-light', 'quarterstaff', 'sling']],
            $this->sorted($this->keys($this->hero('orc', 'wizard')), ['dagger', 'dart', 'crossbow-light', 'quarterstaff', 'sling']),
        );
    }

    // The sheet sorts by name, which isn't what this test is about.
    private function sorted(array $keys, array $order): array
    {
        usort($keys['weapons'], fn ($a, $b) => array_search($a, $order) <=> array_search($b, $order));

        return $keys;
    }

    public function test_race_and_parent_race_add_theirs_with_the_source(): void
    {
        $hero = $this->hero('dwarf-mountain', 'cleric');
        $data = $this->getJson("/api/v1/characters/{$hero->id}")->json('data.equipment_proficiencies');

        // Light armor from both, the hammer only from the parent race.
        $this->assertSame(['Dwarf (Mountain)', 'Cleric'], $data['armor'][0]['sources']);
        $this->assertSame(['Dwarf'], collect($data['weapons'])->firstWhere('key', 'warhammer')['sources']);
    }

    public function test_an_extra_class_gives_less(): void
    {
        $keys = $this->keys($this->hero('orc', 'wizard', multiclasses: ['fighter' => 1]));

        $this->assertSame(['light-armor', 'medium-armor', 'shield'], $keys['armor']); // no heavy armor
        $this->assertContains('martial', $keys['weapons']);
    }

    public function test_a_subclass_counts_from_the_level_it_is_gained(): void
    {
        $this->assertContains('heavy-armor', $this->keys($this->hero('orc', 'cleric', 'life', level: 1))['armor']);
        $this->assertNotContains('martial', $this->keys($this->hero('orc', 'bard', 'valor', level: 2))['weapons']);
        $this->assertContains('martial', $this->keys($this->hero('orc', 'bard', 'valor', level: 3))['weapons']);
    }

    public function test_it_knows_if_one_item_is_covered(): void
    {
        $hammer = $this->weapon('warhammer', 'martial');
        $mace = $this->weapon('mace', 'simple');
        $plate = DndItem::create(['ruleset' => '2014', 'slug' => 'plate-armor', 'item_name' => 'Plate', 'kind' => 'armor', 'category' => 'heavy-armor']);
        $rope = DndItem::create(['ruleset' => '2014', 'slug' => 'rope', 'item_name' => 'Rope', 'kind' => 'other', 'category' => 'gear']);
        $covers = fn (Character $c) => array_map((new EquipmentProficiencies($c))->covers(...), [$hammer, $mace, $plate, $rope]);

        $this->assertSame([false, true, false, null], $covers($this->hero('orc', 'cleric')));
        $this->assertSame([true, true, false, null], $covers($this->hero('dwarf-hill', 'cleric')));
        $this->assertSame([true, true, true, null], $covers($this->hero('orc', 'paladin')));
    }

    public function test_2024_monk_and_rogue_get_part_of_the_martial_weapons(): void
    {
        $scimitar = $this->weapon('scimitar', 'martial', ['finesse', 'light'], '2024');
        $rapier = $this->weapon('rapier', 'martial', ['finesse'], '2024');
        $maul = $this->weapon('maul', 'martial', ['heavy'], '2024');
        $race = DndRace::where(['ruleset' => '2024'])->selectable()->firstOrFail()->slug;
        $covers = fn (string $class) => array_map(
            (new EquipmentProficiencies($this->hero($race, $class, ruleset: '2024')))->covers(...), [$scimitar, $rapier, $maul]);

        $this->assertSame([true, false, false], $covers('monk'));
        $this->assertSame([true, true, false], $covers('rogue'));
    }
}
