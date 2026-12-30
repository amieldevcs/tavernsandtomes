<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CampaignRole;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\GameSession;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndDamageType;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndWeaponProperty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// The party inventory, what characters wear, the campaign's own items, the ledger, and what the
// session log does to all of them.
class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $writer;

    private User $player;

    private User $other;

    private Campaign $campaign;

    private GameSession $session;

    private Character $hero;

    private Character $friend;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        [$this->writer, $this->player, $this->other] = User::factory(3)->create()->all();
        $this->campaign = $this->newCampaign();
        $this->campaign->addMember($this->writer, CampaignRole::Player, isAdmin: true);
        $this->campaign->addMember($this->player);
        $this->campaign->addMember($this->other);
        $this->session = $this->campaign->gameSessions()->create(['session_number' => 1, 'title' => 'One', 'session_date' => '2026-12-01']);

        $race = DndRace::factory()->create(['ruleset' => '2014']);
        $class = DndClass::factory()->create(['ruleset' => '2014']);
        $make = fn (User $user, string $name) => Character::forceCreate(['character_name' => $name, 'user_id' => $user->id,
            'campaign_id' => $this->campaign->campaign_id, 'race_id' => $race->race_id, 'class_id' => $class->class_id, 'alignment' => 'Neutral']);
        $this->hero = $make($this->player, 'Hero');
        $this->friend = $make($this->other, 'Friend');

        DndDamageType::create(['ruleset' => '2014', 'slug' => 'slashing', 'damage_type_name' => 'Slashing']);
        $twoHanded = DndWeaponProperty::create(['ruleset' => '2014', 'slug' => 'two-handed', 'property_name' => 'Two-Handed']);
        foreach ([
            ['longsword', 'weapon', 'weapon'], ['dagger', 'weapon', 'weapon'], ['greataxe', 'weapon', 'weapon'],
            ['plate-armor', 'armor', 'heavy-armor'], ['leather-armor', 'armor', 'light-armor'], ['shield', 'armor', 'shield'],
            ['ring-of-protection', 'accessory', 'ring', true, true], ['cloak-of-protection', 'accessory', 'wondrous-item', true, true],
            ['potion-of-healing', 'other', 'potion', true], ['potion-of-climbing', 'other', 'potion', true],
            ['rope', 'other', 'gear'], ['rations', 'other', 'gear'], ['arrow', 'other', 'ammunition'],
        ] as $row) {
            [$slug, $kind, $category, $magical, $attune] = $row + [3 => false, 4 => false];
            $item = DndItem::create(['ruleset' => '2014', 'slug' => $slug, 'item_name' => ucwords(str_replace('-', ' ', $slug)), 'kind' => $kind,
                'category' => $category, 'is_magical' => $magical, 'requires_attunement' => $attune, 'cost_cp' => 100]);
            if ($kind === 'weapon') {
                $item->weaponStats()->create(['weapon_class' => 'martial', 'range_type' => 'melee', 'damage_dice' => '1d8']);
            } elseif ($kind === 'armor') {
                $item->armorStats()->create(['base_ac' => $category === 'shield' ? 2 : 15]);
            }
            $this->ids[$slug] = $item->item_id;
        }
        DndItem::find($this->ids['greataxe'])->weaponProperties()->attach($twoHanded);
        $flame = DndItem::create(['ruleset' => '2014', 'slug' => 'flame-tongue', 'item_name' => 'Flame Tongue', 'kind' => 'weapon', 'category' => 'weapon',
            'rarity' => 'rare', 'is_magical' => true, 'is_magic_type' => true, 'requires_attunement' => true, 'name_pattern' => 'Flame Tongue {item}']);
        $flame->baseItems()->attach($this->ids['longsword']);
        $this->ids['flame-tongue'] = $flame->item_id;

        Sanctum::actingAs($this->writer);
    }

    // ---- Helpers ------------------------------------------------------------------------------

    private function newCampaign(): Campaign
    {
        // refresh(): the ruleset is a column default, which a new model doesn't have yet.
        return Campaign::create(['campaign_name' => 'C', 'description' => 'D', 'created_by' => $this->writer->id,
            'campaign_start_date' => '2026-12-01'])->refresh();
    }

    private function url(string $path = 'inventory'): string
    {
        return "/api/v1/campaigns/{$this->campaign->campaign_id}/{$path}";
    }

    private function give(string $slug, ?Character $to = null, int $quantity = 1, array $more = []): int
    {
        return $this->postJson($this->url(), ['item_id' => $this->ids[$slug], 'quantity' => $quantity, 'character_id' => $to?->id] + $more)
            ->assertCreated()->json('data.id');
    }

    private function wear(int $id, ?string $slot = 'auto')
    {
        return $this->putJson("/api/v1/inventory/{$id}/slot", ['slot' => $slot]);
    }

    /** @return array<string, int> "owner/slot/name" => quantity */
    private function state(): array
    {
        $names = [null => 'party', $this->hero->id => 'hero', $this->friend->id => 'friend'];
        $state = [];
        foreach ($this->getJson($this->url())->assertOk()->json('data.items') as $i) {
            $key = $names[$i['character_id']].'/'.($i['slot'] ?? 'bag').'/'.$i['name'];
            $state[$key] = ($state[$key] ?? 0) + $i['quantity'];
        }
        ksort($state);

        return $state;
    }

    private function log(string $action, array $details, array $more = [])
    {
        return $this->postJson("/api/v1/game-sessions/{$this->session->session_id}/events",
            ['log_type' => 'loot', 'log_action' => $action, 'details' => $details] + $more);
    }

    private function editLog(string $id, array $data)
    {
        return $this->patchJson("/api/v1/game-sessions/{$this->session->session_id}/events/{$id}", $data);
    }

    private function deleteLog(string $id)
    {
        return $this->deleteJson("/api/v1/game-sessions/{$this->session->session_id}/events/{$id}");
    }

    private function money(): array
    {
        $data = $this->getJson($this->url())->json('data');

        return [$data['party_money_cp'], collect($data['characters'])->firstWhere('id', $this->hero->id)['money_cp']];
    }

    // ---- Owning -------------------------------------------------------------------------------

    public function test_the_same_thing_stacks_and_a_different_copy_does_not(): void
    {
        $this->give('rope');
        $this->give('rope', quantity: 2);
        $this->give('longsword');
        $this->give('longsword', more: ['bonus' => 1]);
        $this->give('longsword', more: ['magic_type_id' => $this->ids['flame-tongue'], 'bonus' => 2]);

        $this->assertSame(['party/bag/Flame Tongue Longsword +2' => 1, 'party/bag/Longsword' => 1, 'party/bag/Longsword +1' => 1, 'party/bag/Rope' => 3], $this->state());

        $items = collect($this->getJson($this->url())->json('data.items'))->keyBy('name');
        $this->assertSame('uncommon', $items['Longsword +1']['rarity']);
        $this->assertTrue($items['Longsword +1']['is_magical']);
        $this->assertSame('rare', $items['Flame Tongue Longsword +2']['rarity']);
        $this->assertTrue($items['Flame Tongue Longsword +2']['requires_attunement']);
    }

    public function test_a_magic_type_only_goes_on_what_it_fits(): void
    {
        $this->postJson($this->url(), ['item_id' => $this->ids['greataxe'], 'quantity' => 1, 'magic_type_id' => $this->ids['flame-tongue']])
            ->assertJsonValidationErrors('magic_type_id');
    }

    public function test_who_may_do_what(): void
    {
        $party = $this->give('rope');
        $mine = $this->give('dagger', $this->hero);
        $theirs = $this->give('dagger', $this->friend);

        Sanctum::actingAs($this->player);
        $this->getJson($this->url())->assertOk();
        $this->wear($mine)->assertNoContent();
        // A player arranges their own things, and nothing else.
        $this->wear($theirs)->assertForbidden();
        $this->wear($party)->assertForbidden();
        $this->postJson($this->url(), ['item_id' => $this->ids['rope'], 'quantity' => 1])->assertForbidden();
        $this->postJson("/api/v1/inventory/{$party}/move", ['character_id' => $this->hero->id, 'quantity' => 1])->assertForbidden();
        $this->postJson("/api/v1/inventory/{$mine}/sell", ['quantity' => 1, 'amount_cp' => 1])->assertForbidden();
        $this->patchJson("/api/v1/inventory/{$mine}", ['bonus' => 3])->assertForbidden();
        $this->deleteJson("/api/v1/inventory/{$mine}")->assertForbidden();
        $this->patchJson($this->url("compendium/{$this->ids['rope']}"), ['item_name' => 'X'])->assertForbidden();

        Sanctum::actingAs(User::factory()->create());
        foreach (['inventory', 'compendium', 'ledger'] as $path) {
            $this->getJson($this->url($path))->assertForbidden();
        }
        $this->wear($mine, null)->assertForbidden();
    }

    public function test_tags(): void
    {
        $this->give('potion-of-healing', more: ['tags' => ['Quest Item ', 'quest item']]);
        $this->give('rations');
        $this->give('potion-of-climbing', more: ['tags' => ['unconsumable']]);

        $tags = collect($this->getJson($this->url())->json('data.items'))->pluck('tags', 'name');
        $this->assertSame(['potion', 'consumable', 'quest item'], $tags['Potion Of Healing']);
        $this->assertSame(['food', 'consumable'], $tags['Rations']);
        $this->assertNotContains('consumable', $tags['Potion Of Climbing']);
    }

    // ---- Wearing ------------------------------------------------------------------------------

    public function test_a_single_slot_replaces_and_a_stack_gives_one(): void
    {
        $this->wear($this->give('leather-armor', $this->hero))->assertNoContent();
        $this->wear($this->give('plate-armor', $this->hero))->assertNoContent();
        $daggers = $this->give('dagger', $this->hero, 3);
        $this->wear($daggers, 'right_hand')->assertNoContent();
        $this->wear($daggers, 'left_hand')->assertNoContent();
        $this->wear($this->give('cloak-of-protection', $this->hero))->assertNoContent();

        $this->assertSame([
            'hero/armor/Plate Armor' => 1, 'hero/bag/Dagger' => 1, 'hero/bag/Leather Armor' => 1,
            'hero/cloak/Cloak Of Protection' => 1, 'hero/left_hand/Dagger' => 1, 'hero/right_hand/Dagger' => 1,
        ], $this->state());

        // Off again: back on the stack.
        $worn = collect($this->getJson($this->url())->json('data.items'))->firstWhere('slot', 'left_hand')['id'];
        $this->wear($worn, null)->assertNoContent();
        $this->assertSame(2, $this->state()['hero/bag/Dagger']);
        $this->wear($this->give('plate-armor', $this->hero), 'head')->assertJsonValidationErrors('slot');
    }

    public function test_two_handed_weapons_and_shields(): void
    {
        $sword = $this->give('longsword', $this->hero);
        $shield = $this->give('shield', $this->hero);
        $axe = $this->give('greataxe', $this->hero);
        $this->wear($sword);
        $this->wear($shield);
        $this->assertSame(['hero/bag/Greataxe' => 1, 'hero/left_hand/Shield' => 1, 'hero/right_hand/Longsword' => 1], $this->state());

        $this->wear($axe, 'left_hand')->assertNoContent();
        $this->assertSame(['hero/bag/Longsword' => 1, 'hero/bag/Shield' => 1, 'hero/right_hand/Greataxe' => 1], $this->state());

        $this->wear($shield)->assertNoContent();
        $this->assertArrayHasKey('hero/bag/Greataxe', $this->state());

        // Two shields: the second takes the place of the first, in whichever hand.
        $this->wear($this->give('shield', $this->hero, 1, ['bonus' => 1]), 'right_hand')->assertNoContent();
        $this->assertSame(1, $this->state()['hero/bag/Shield']);
    }

    public function test_rings_and_attunement(): void
    {
        $rings = $this->give('ring-of-protection', $this->hero, 5);
        foreach (range(1, 3) as $_) {
            $this->wear($rings)->assertNoContent();
        }
        $this->wear($rings)->assertJsonValidationErrors('slot');

        // Four attuned is over the limit of 3, but allowed: the app only warns.
        $worn = collect($this->getJson($this->url())->json('data.items'))->where('slot', 'ring')->pluck('id');
        foreach ([...$worn, $rings] as $id) {
            $this->putJson("/api/v1/inventory/{$id}/attunement", ['is_attuned' => true])->assertNoContent();
        }
        $this->assertCount(4, collect($this->getJson($this->url())->json('data.items'))->where('is_attuned', true));
        $this->assertSame(5, array_sum($this->state()));

        $this->putJson("/api/v1/inventory/{$this->give('rope', $this->hero)}/attunement", ['is_attuned' => true])->assertUnprocessable();

        // Attunement ends when somebody else gets it.
        $this->postJson("/api/v1/inventory/{$worn[0]}/move", ['character_id' => $this->friend->id, 'quantity' => 1])->assertNoContent();
        $this->assertFalse(collect($this->getJson($this->url())->json('data.items'))->firstWhere('character_id', $this->friend->id)['is_attuned']);
    }

    public function test_taking_an_item_off_ends_its_attunement(): void
    {
        $attuned = fn () => collect($this->getJson($this->url())->json('data.items'))->where('is_attuned', true)->pluck('name')->all();
        $cloak = $this->give('cloak-of-protection', $this->hero);
        $this->wear($cloak);
        $this->putJson("/api/v1/inventory/{$cloak}/attunement", ['is_attuned' => true])->assertNoContent();
        $this->assertCount(1, $attuned());

        $this->wear($cloak, null)->assertNoContent();
        $this->assertSame([], $attuned());

        // Also when another one takes its place.
        $this->wear($cloak);
        $this->putJson("/api/v1/inventory/{$cloak}/attunement", ['is_attuned' => true])->assertNoContent();
        $this->wear($this->give('cloak-of-protection', $this->hero, 1, ['note' => 'the other one']))->assertNoContent();
        $this->assertSame([], $attuned());
    }

    public function test_a_weapon_from_utility_changes_places_with_the_one_in_the_right_hand(): void
    {
        $sword = $this->give('longsword', $this->hero, 1, ['magic_type_id' => $this->ids['flame-tongue']]);
        $dagger = $this->give('dagger', $this->hero);
        $this->wear($sword);
        $this->putJson("/api/v1/inventory/{$sword}/attunement", ['is_attuned' => true])->assertNoContent();
        $this->wear($dagger, 'utility')->assertNoContent();

        $this->wear($dagger, 'right_hand')->assertNoContent();
        $items = collect($this->getJson($this->url())->json('data.items'))->keyBy('id');
        $this->assertSame(['utility', true, 'right_hand'], [$items[$sword]['slot'], $items[$sword]['is_attuned'], $items[$dagger]['slot']]);

        // A shield can't hang in Utility, so that one goes to the bag.
        $shield = $this->give('shield', $this->hero);
        $this->wear($shield, 'right_hand')->assertNoContent();
        $this->wear($sword, 'right_hand')->assertNoContent();
        $this->assertArrayHasKey('hero/bag/Shield', $this->state());
    }

    public function test_the_pouch_holds_5_potions_and_the_belt_3(): void
    {
        $healing = $this->give('potion-of-healing', $this->hero, 3);
        $this->give('potion-of-climbing', $this->hero, 2);
        $this->postJson($this->url(), ['item_id' => $this->ids['potion-of-healing'], 'quantity' => 1, 'character_id' => $this->hero->id])
            ->assertJsonValidationErrors('quantity');

        $this->wear($healing);
        $this->wear($healing);
        $this->assertSame(['hero/bag/Potion Of Climbing' => 2, 'hero/bag/Potion Of Healing' => 1, 'hero/potion/Potion Of Healing' => 2], $this->state());

        $this->give('potion-of-healing', $this->hero, 2); // the pouch has room again
        $this->wear($healing);
        $this->wear($healing)->assertJsonValidationErrors('slot');
        // 4 in the pouch: three from the belt don't fit back.
        $belt = collect($this->getJson($this->url())->json('data.items'))->firstWhere('slot', 'potion');
        $this->wear($belt['id'], null)->assertJsonValidationErrors('quantity');

        Sanctum::actingAs($this->player);
        $this->postJson("/api/v1/inventory/{$belt['id']}/use")->assertNoContent();
        $this->assertSame(2, $this->state()['hero/potion/Potion Of Healing']);
    }

    public function test_only_consumables_are_used_up(): void
    {
        $this->postJson("/api/v1/inventory/{$this->give('longsword', $this->hero)}/use")->assertUnprocessable();
        $jug = $this->give('potion-of-healing', $this->hero, 1, ['tags' => ['unconsumable']]);
        $this->postJson("/api/v1/inventory/{$jug}/use")->assertUnprocessable();
        $this->postJson("/api/v1/inventory/{$this->give('arrow', $this->hero, 20)}/use", ['quantity' => 21])->assertUnprocessable();
    }

    public function test_the_sheet_shows_the_same_items(): void
    {
        $this->wear($this->give('shield', $this->hero, 1, ['bonus' => 1]));
        $sheet = $this->getJson("/api/v1/characters/{$this->hero->id}")->assertOk();
        $sheet->assertJsonPath('data.items.0.name', 'Shield +1')->assertJsonPath('data.items.0.is_equipped', true)
            ->assertJsonPath('data.items.0.is_proficient', false)
            ->assertJsonPath('data.items.0.armor.base_ac', 3) // the +1 is counted
            ->assertJsonPath('data.item_limits.slots.ring', 3);
    }

    // ---- The campaign's own items ---------------------------------------------------------------

    public function test_editing_a_shared_item_changes_it_for_this_campaign_only(): void
    {
        $this->give('longsword', $this->hero);
        $edited = $this->patchJson($this->url("compendium/{$this->ids['longsword']}"), [
            'item_name' => 'Ancestral Blade', 'rarity' => 'unique', 'weapon' => ['damage_dice' => '2d8', 'damage_type' => 'Slashing'],
        ])->assertOk()->assertJsonPath('data.origin', 'edited')->assertJsonPath('data.weapon.damage_type', 'Slashing')->json('data.id');

        $this->assertNotSame($this->ids['longsword'], $edited);
        $this->assertArrayHasKey('hero/bag/Ancestral Blade', $this->state()); // the one already owned too
        $names = collect($this->getJson($this->url('compendium'))->json('data'))->pluck('name');
        $this->assertContains('Ancestral Blade', $names);
        $this->assertNotContains('Longsword', $names);

        // An old id still works, and magic types still fit.
        $this->give('longsword', more: ['magic_type_id' => $this->ids['flame-tongue']]);
        $this->assertArrayHasKey('party/bag/Flame Tongue Ancestral Blade', $this->state());
        $this->getJson($this->url("compendium/{$this->ids['flame-tongue']}"))->assertJsonPath('bases', [['id' => $edited, 'name' => 'Ancestral Blade']]);

        // The rules, and with them every other campaign, still have the original.
        $this->assertSame('Longsword', DndItem::where('slug', 'longsword')->sole()->item_name);
        $second = $this->newCampaign();
        $second->addMember($this->writer, CampaignRole::Player, isAdmin: true);
        $this->getJson("/api/v1/campaigns/{$second->campaign_id}/compendium/{$edited}")->assertNotFound();

        // And back to the original.
        $this->deleteJson($this->url("compendium/{$edited}"))->assertNoContent();
        $this->assertArrayHasKey('hero/bag/Longsword', $this->state());
        $this->deleteJson($this->url("compendium/{$this->ids['longsword']}"))->assertForbidden();
    }

    public function test_homebrew_says_where_it_is_worn_and_what_it_adds(): void
    {
        $bonuses = [['target' => 'ac', 'type' => 'add', 'value' => 1], ['target' => 'dex', 'type' => 'at_least', 'value' => 19]];
        $id = $this->postJson($this->url('compendium'), [
            'item_name' => 'Stompers', 'category' => 'gear', 'equip_slot' => 'boots', 'bonuses' => $bonuses,
        ])->assertCreated()->assertJsonPath('data.equip_slot', 'boots')->assertJsonPath('data.slots', ['boots'])
            ->assertJsonPath('data.bonuses', $bonuses)->json('data.id');

        $this->wear($this->postJson($this->url(), ['item_id' => $id, 'quantity' => 1, 'character_id' => $this->hero->id])->json('data.id'))->assertNoContent();
        $this->assertSame(['hero/boots/Stompers' => 1], $this->state());

        // Automatic again, and no bonuses is NULL like everywhere else.
        $this->patchJson($this->url("compendium/{$id}"), ['equip_slot' => null, 'bonuses' => []])->assertOk()
            ->assertJsonPath('data.slots.0', 'utility')->assertJsonPath('data.bonuses', []);
        $this->assertDatabaseHas('dnd_items', ['item_id' => $id, 'bonuses' => null]);

        // Automatic goes by the name, also for gear somebody only typed.
        $this->patchJson($this->url("compendium/{$id}"), ['item_name' => 'Muddy Boots'])->assertJsonPath('data.slots.0', 'boots');

        // A sword goes in a hand, whatever somebody filled in.
        $this->patchJson($this->url("compendium/{$id}"), ['category' => 'weapon', 'equip_slot' => 'boots'])->assertOk()
            ->assertJsonPath('data.slots.0', 'right_hand');

        $this->patchJson($this->url("compendium/{$id}"), ['equip_slot' => 'ring'])->assertJsonValidationErrors('equip_slot');
        $this->patchJson($this->url("compendium/{$id}"), ['bonuses' => [['target' => 'luck', 'type' => 'add', 'value' => 1]]])->assertJsonValidationErrors('bonuses.0.target');
        $this->patchJson($this->url("compendium/{$id}"), ['bonuses' => [['target' => 'ac', 'type' => 'add']]])->assertJsonValidationErrors('bonuses.0.value');
    }

    public function test_a_tag_says_where_homebrew_is_worn(): void
    {
        // The name says nothing; the tag of the item does.
        $id = $this->postJson($this->url('compendium'), ['item_name' => 'Warthog', 'category' => 'gear', 'tags' => ['boots']])
            ->assertCreated()->assertJsonPath('data.slots.0', 'boots')->json('data.id');
        $add = fn (array $item) => $this->postJson($this->url(), ['quantity' => 1, 'character_id' => $this->hero->id, ...$item])->assertCreated()->json('data');
        $this->wear($add(['item_id' => $id])['id'], 'boots')->assertNoContent();
        $this->assertSame(['hero/boots/Warthog' => 1], $this->state());

        // So does a tag on one copy, which is where Add Item puts them. A tag beats the name.
        $this->assertSame('cloak', $add(['name' => 'Belt of Feathers', 'tags' => ['cloak']])['slots'][0]);
        $this->assertSame('ring', $add(['name' => 'Moonlight', 'tags' => ['Ring']])['slots'][0]);

        // An item from the rules stays what it is.
        $this->assertSame('utility', $add(['item_id' => $this->ids['rope'], 'tags' => ['boots']])['slots'][0]);
        $this->assertSame(['right_hand', 'left_hand', 'utility'], $add(['item_id' => $this->ids['dagger'], 'tags' => ['belt']])['slots']);
    }

    public function test_homebrew_with_a_picture(): void
    {
        Storage::fake('public');
        $id = $this->postJson($this->url('compendium'), ['item_name' => 'Alchemy Jug', 'category' => 'wondrous-item', 'rarity' => 'unique', 'requires_attunement' => true])
            ->assertCreated()->assertJsonPath('data.origin', 'homebrew')->assertJsonPath('data.is_magical', true)->json('data.id');
        $url = $this->post($this->url("compendium/{$id}/image"), ['image' => UploadedFile::fake()->image('jug.png')], ['Accept' => 'application/json'])
            ->assertOk()->json('data.image_url');
        $this->assertNotNull($url);
        $this->assertCount(1, Storage::disk('public')->allFiles());

        $this->postJson($this->url(), ['item_id' => $id, 'quantity' => 1])->assertCreated();
        $this->deleteJson($this->url("compendium/{$id}"))->assertUnprocessable(); // somebody has it
        $this->deleteJson('/api/v1/inventory/'.$this->getJson($this->url())->json('data.items.0.id'))->assertNoContent();
        $this->deleteJson($this->url("compendium/{$id}"))->assertNoContent();
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    // ---- The session log ------------------------------------------------------------------------

    public function test_loot_goes_into_the_inventory_and_a_deleted_line_takes_it_out(): void
    {
        $line = $this->log('looted', ['gold_delta' => 12.5, 'loot' => [
            ['name' => 'rope', 'quantity' => 2],
            ['name' => 'Ruby', 'value_cp' => 5000, 'is_magical' => true],
        ]])->assertCreated()
            ->assertJsonPath('data.details.loot.0.item_id', $this->ids['rope']) // recognised by name
            ->assertJsonPath('data.details.to_name', 'Party')->json('data.id');

        $this->assertSame(['party/bag/Rope' => 2, 'party/bag/Ruby' => 1], $this->state());
        $this->assertSame([1250, 0], $this->money());
        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")->assertJsonPath('data.party_gold', 12.5);

        $this->deleteLog($line)->assertNoContent();
        $this->assertSame([], $this->state());
        $this->assertSame([0, 0], $this->money());
    }

    public function test_using_a_potion_takes_the_one_on_the_belt_first(): void
    {
        $potions = $this->give('potion-of-healing', $this->hero, 3);
        $this->wear($potions);
        $line = $this->log('used', ['from_character' => $this->hero->id, 'items' => [['name' => 'Potion of Healing', 'quantity' => 2]]])
            ->assertCreated()->json('data.id');
        $this->assertSame(['hero/bag/Potion Of Healing' => 1], $this->state());

        // One instead of two: the difference comes back.
        $this->editLog($line, ['details' => ['from_character' => $this->hero->id, 'items' => [['name' => 'Potion of Healing', 'quantity' => 1]]]])->assertOk();
        $this->assertSame(2, $this->state()['hero/bag/Potion Of Healing']);

        // More than there is, or something nobody has: refused, and no line is left behind.
        $before = $this->session->events()->count();
        $this->log('used', ['from_character' => $this->hero->id, 'items' => [['name' => 'Potion of Healing', 'quantity' => 9]]])->assertUnprocessable();
        $this->log('used', ['items' => [['name' => 'Dragon Egg']]])->assertUnprocessable();
        $this->assertSame($before, $this->session->events()->count());
        $this->assertDatabaseMissing('dnd_items', ['item_name' => 'Dragon Egg']);
    }

    public function test_giving_and_selling_through_the_log(): void
    {
        $this->give('longsword', null, 1, ['bonus' => 1, 'tags' => ['quest item'], 'value_cp' => 700]);
        $sword = ['name' => 'Longsword +1', 'item_id' => $this->ids['longsword'], 'bonus' => 1, 'value_cp' => 700];
        $give = $this->log('gave', ['to_character' => $this->hero->id, 'items' => [$sword]])->assertCreated()
            ->assertJsonPath('data.details.from_name', 'Party')->assertJsonPath('data.details.to_name', 'Hero')->json('data.id');
        $this->assertSame(['hero/bag/Longsword +1' => 1], $this->state());
        $this->assertSame(['quest item'], $this->getJson($this->url())->json('data.items.0.own_tags')); // it's still the same sword

        $sell = $this->log('sold', ['from_character' => $this->hero->id, 'items' => [$sword], 'gold_delta' => 7, 'gold_character' => $this->hero->id])
            ->assertCreated()->json('data.id');
        $this->assertSame([], $this->state());
        $this->assertSame([0, 700], $this->money());
        $this->getJson($this->url('ledger'))->assertJsonPath('data.0.type', 'sold')->assertJsonPath('data.0.items', 'Longsword +1')
            ->assertJsonPath('data.0.session_number', 1)->assertJsonPath('data.0.from_log', true);

        // The sword is sold, so handing it over can't be undone; a typo can still be fixed.
        $this->deleteLog($give)->assertUnprocessable();
        $this->editLog($give, ['note' => 'For the hero'])->assertOk();
        $this->deleteLog($sell)->assertNoContent();
        $this->deleteLog($give)->assertNoContent();
        $this->assertSame(['party/bag/Longsword +1' => 1], $this->state());
        $this->log('gave', ['items' => [$sword]])->assertUnprocessable(); // to the party, from the party
    }

    public function test_an_item_given_to_an_npc_leaves_the_inventory(): void
    {
        $this->give('rope', $this->hero, 3);
        $rope = fn (int $quantity) => ['from_character' => $this->hero->id, 'items' => [['name' => 'Rope', 'quantity' => $quantity]]];
        $line = $this->log('gave', [...$rope(2), 'to_npc' => 'Volo'])->assertCreated()
            ->assertJsonPath('data.details.to_name', 'Volo')->assertJsonPath('data.details.to_npc', 'Volo')->json('data.id');
        $this->assertSame(['hero/bag/Rope' => 1], $this->state());

        // It was for a friend after all, and then for the NPC again.
        $this->editLog($line, ['details' => [...$rope(2), 'to_character' => $this->friend->id]])->assertOk();
        $this->assertSame(3, array_sum($this->state()));
        $this->editLog($line, ['details' => [...$rope(2), 'to_npc' => 'Volo']])->assertOk();
        $this->assertSame(['hero/bag/Rope' => 1], $this->state());

        // Deleted: the hero has it back.
        $this->deleteLog($line)->assertNoContent();
        $this->assertSame(['hero/bag/Rope' => 3], $this->state());

        // From the party works too, but never to both at once, and never more than there is.
        $this->log('gave', [...$rope(1), 'to_npc' => 'Volo', 'to_character' => $this->friend->id])->assertUnprocessable();
        $this->log('gave', [...$rope(9), 'to_npc' => 'Volo'])->assertUnprocessable();
        $this->give('rope', null, 1);
        $this->log('gave', ['items' => [['name' => 'Rope']], 'to_npc' => 'Volo'])->assertCreated();
        $this->assertSame(['hero/bag/Rope' => 3], $this->state());
    }

    // ---- Characters present ---------------------------------------------------------------------

    public function test_a_session_remembers_who_was_present(): void
    {
        $url = $this->url('game-sessions');
        $start = fn (array $more) => $this->postJson($url, ['title' => 'Two', 'session_date' => '2026-12-08'] + $more);
        $id = $start(['participants' => [$this->hero->id]])->assertCreated()
            ->assertJsonPath('data.session_participants', [$this->hero->id])->json('data.session_id');
        $this->assertDatabaseHas('session_participants', ['session_id' => $id, 'character_id' => $this->hero->id, 'user_id' => $this->player->id]);

        $one = "/api/v1/game-sessions/{$id}";
        $this->patchJson($one, ['title' => 'Renamed'])->assertOk()->assertJsonPath('data.session_participants', [$this->hero->id]);
        $this->patchJson($one, ['participants' => [$this->friend->id]])->assertOk()->assertJsonPath('data.session_participants', [$this->friend->id]);
        $this->getJson($one)->assertJsonPath('data.session_participants', [$this->friend->id]);
        $this->getJson($url)->assertJsonPath('data.0.session_participants', [$this->friend->id]);
        $start([])->assertCreated()->assertJsonPath('data.session_participants', []);

        // Somebody from another table.
        $stranger = $this->hero->replicate()->forceFill(['campaign_id' => $this->newCampaign()->campaign_id]);
        $stranger->save();
        $start(['participants' => [$stranger->id]])->assertJsonValidationErrors('participants.0');
    }

    public function test_deleting_a_session_undoes_all_of_it(): void
    {
        $this->log('looted', ['loot' => [['name' => 'Rope']], 'gold_delta' => 5]);
        $this->log('gave', ['to_character' => $this->hero->id, 'items' => [['name' => 'Rope']]]);
        $this->log('received', ['gold_delta' => 3, 'gold_character' => $this->hero->id]);
        $this->assertSame([500, 300], $this->money());

        $this->deleteJson("/api/v1/game-sessions/{$this->session->session_id}")->assertNoContent();
        $this->assertSame([], $this->state());
        $this->assertSame([0, 0], $this->money());
    }

    public function test_gold_a_character_already_spent_cannot_be_taken_back(): void
    {
        $line = $this->log('received', ['gold_delta' => 3, 'gold_character' => $this->hero->id])->json('data.id');
        $this->postJson($this->url('ledger'), ['amount_cp' => -200, 'character_id' => $this->hero->id])->assertNoContent();

        $this->deleteLog($line)->assertJsonValidationErrors('details.gold_delta');
        $this->editLog($line, ['details' => ['gold_delta' => 1, 'gold_character' => $this->hero->id]])->assertUnprocessable();
        $this->editLog($line, ['details' => ['gold_delta' => 3, 'gold_character' => $this->friend->id]])->assertUnprocessable();
        $this->deleteJson("/api/v1/game-sessions/{$this->session->session_id}")->assertUnprocessable();
        $this->assertDatabaseHas('game_sessions', ['session_id' => $this->session->session_id]);
        $this->assertSame([0, 100], $this->money());

        // With the money back it can be deleted.
        $this->postJson($this->url('ledger'), ['amount_cp' => 200, 'character_id' => $this->hero->id])->assertNoContent();
        $this->deleteLog($line)->assertNoContent();
        $this->assertSame([0, 0], $this->money());
    }

    // Earned and spent in the same session, with the lines dragged into another order.
    public function test_a_session_is_undone_as_a_whole(): void
    {
        $gold = fn (int $delta) => $this->log($delta > 0 ? 'received' : 'spent', ['gold_delta' => $delta, 'gold_character' => $this->hero->id])->json('data.id');
        $ids = [$gold(3), $gold(-3)];
        $this->putJson("/api/v1/game-sessions/{$this->session->session_id}/events/order", ['ids' => array_reverse($ids)])->assertOk();

        $this->deleteJson("/api/v1/game-sessions/{$this->session->session_id}")->assertNoContent();
        $this->assertSame([0, 0], $this->money());
    }

    public function test_only_an_admin_deletes_a_finished_session(): void
    {
        $url = "/api/v1/game-sessions/{$this->session->session_id}";
        $this->campaign->members()->updateExistingPivot($this->other->id, ['is_story_writer' => true]);
        $this->postJson("{$url}/finish")->assertOk();

        Sanctum::actingAs($this->other); // a story writer
        $this->deleteJson($url)->assertForbidden();
        Sanctum::actingAs($this->writer); // the admin
        $this->deleteJson($url)->assertNoContent();
    }

    // ---- Money ----------------------------------------------------------------------------------

    public function test_the_ledger(): void
    {
        $this->postJson($this->url('ledger'), ['amount_cp' => 1_000_000, 'description' => 'An astral diamond'])->assertNoContent();
        $this->postJson($this->url('ledger'), ['amount_cp' => -250, 'items' => 'Room at the inn', 'session_id' => $this->session->session_id])->assertNoContent();
        $this->postJson($this->url('ledger/transfer'), ['to_character_id' => $this->hero->id, 'amount_cp' => 1000])->assertNoContent();
        $this->assertSame([998_750, 1000], $this->money());
        $this->postJson($this->url('ledger/transfer'), ['amount_cp' => 5])->assertUnprocessable();

        // The session shows the money from before it and its own.
        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")
            ->assertJsonPath('data.session_gold', -2.5)->assertJsonPath('data.party_gold', 9987.5);
        $this->getJson($this->url('game-sessions'))->assertJsonPath('data.0.party_gold', 9987.5);

        // Nobody spends what they don't have.
        $this->postJson($this->url('ledger'), ['amount_cp' => -1001, 'character_id' => $this->hero->id])->assertJsonValidationErrors('amount_cp');
        $this->assertSame([998_750, 1000], $this->money());

        // Both halves of a transfer go together.
        $entry = collect($this->getJson($this->url('ledger'))->json('data'))->firstWhere('character_id', $this->hero->id)['id'];
        $this->deleteJson($this->url("ledger/{$entry}"))->assertNoContent();
        $this->assertSame([999_750, 0], $this->money());
    }

    /** @return array<string, int> only the coins there are */
    private function coins(?Character $of = null): array
    {
        $data = $this->getJson($this->url())->assertOk()->json('data');

        return array_filter($of ? collect($data['characters'])->firstWhere('id', $of->id)['coins'] : $data['party_coins']);
    }

    public function test_coins_only_become_bigger_ones_in_an_exchange(): void
    {
        $add = fn (int $copper, string $coin, ?Character $to = null) => $this->postJson($this->url('ledger'), ['amount_cp' => $copper, 'coin' => $coin, 'character_id' => $to?->id]);
        $add(1500, 'sp')->assertNoContent();
        $this->assertSame(['sp' => 150], $this->coins());

        // Small coins pay for something priced in gold.
        $add(-500, 'gp')->assertNoContent();
        $this->assertSame(['sp' => 100], $this->coins());

        $exchange = fn (array $data) => $this->postJson($this->url('ledger/exchange'), $data);
        $exchange(['from' => 'sp', 'to' => 'gp', 'count' => 95])->assertJsonValidationErrors('count'); // 9.5 gp
        $exchange(['from' => 'sp', 'to' => 'gp', 'count' => 110])->assertJsonValidationErrors('count'); // not that many
        $exchange(['from' => 'gp', 'to' => 'gp', 'count' => 1])->assertJsonValidationErrors('to');
        $exchange(['from' => 'sp', 'to' => 'gp', 'count' => 90])->assertNoContent();
        $this->assertSame(['gp' => 9, 'sp' => 10], $this->coins());
        $this->assertSame([1000, 0], $this->money()); // worth the same
        $entry = $this->getJson($this->url('ledger'))->assertJsonPath('data.0.type', 'exchange')->assertJsonPath('data.0.amount_cp', 0)
            ->assertJsonPath('data.0.coins.sp', -90)->json('data.0.id');
        $this->getJson("/api/v1/game-sessions/{$this->session->session_id}")->assertJsonPath('data.party_coins.gp', 9);

        // Taken back, like any other entry.
        $this->deleteJson($this->url("ledger/{$entry}"))->assertNoContent();
        $this->assertSame(['sp' => 100], $this->coins());

        // The receiver gets the coins the giver handed over.
        $this->postJson($this->url('ledger/transfer'), ['to_character_id' => $this->hero->id, 'amount_cp' => 300])->assertNoContent();
        $this->assertSame([['sp' => 70], ['sp' => 30]], [$this->coins(), $this->coins($this->hero)]);
        $this->getJson("/api/v1/characters/{$this->hero->id}")->assertJsonPath('data.coins.sp', 30)->assertJsonPath('data.money_cp', 300);

        Sanctum::actingAs($this->other);
        $exchange(['from' => 'sp', 'to' => 'gp', 'count' => 10])->assertForbidden();
    }

    public function test_the_log_keeps_the_coins_it_was_told(): void
    {
        $line = $this->log('looted', ['loot' => [['name' => 'Rope']], 'gold_delta' => 20, 'gold_coin' => 'pp'])
            ->assertCreated()->assertJsonPath('data.details.gold_coin', 'pp')->json('data.id');
        $this->assertSame(['pp' => 2], $this->coins());

        // 3 gp for a room: a platinum piece is broken, and the 7 gp of change come back.
        $this->log('spent', ['gold_delta' => -3])->assertCreated();
        $this->assertSame(['gp' => 7, 'pp' => 1], $this->sorted($this->coins()));

        // It was silver after all. The change for the room stays right.
        $this->editLog($line, ['details' => ['loot' => [['name' => 'Rope']], 'gold_delta' => 20, 'gold_coin' => 'sp']])->assertOk();
        $this->assertSame(1700, $this->money()[0]);
        $this->log('looted', ['gold_delta' => 1, 'gold_coin' => 'doubloon'])->assertJsonValidationErrors('details.gold_coin');
    }

    /** @param array<string, int> $coins */
    private function sorted(array $coins): array
    {
        ksort($coins);

        return $coins;
    }

    public function test_only_admins_and_story_writers_add_items_and_write_in_the_ledger(): void
    {
        $mine = ['character_id' => $this->hero->id];
        $this->postJson($this->url('ledger'), ['amount_cp' => 1000, ...$mine])->assertNoContent();
        $this->postJson($this->url('ledger'), ['amount_cp' => 500, ...$mine])->assertNoContent();
        $entry = $this->getJson($this->url('ledger'))->json('data.0.id');
        $ruby = $this->postJson($this->url(), ['name' => 'Ruby', 'quantity' => 2])->json('data.id');
        $calls = fn () => [
            $this->postJson($this->url(), ['name' => 'Rope', 'quantity' => 1]),
            $this->postJson($this->url('compendium'), ['item_name' => 'Moon Blade', 'kind' => 'weapon', 'category' => 'weapon']),
            $this->postJson($this->url('ledger'), ['amount_cp' => -100, ...$mine]),
            $this->postJson($this->url('ledger/transfer'), ['from_character_id' => $this->hero->id, 'amount_cp' => 100]),
            $this->postJson($this->url('ledger/exchange'), ['from' => 'gp', 'to' => 'sp', 'count' => 1, ...$mine]),
            $this->postJson("/api/v1/inventory/{$ruby}/sell", ['quantity' => 1, 'amount_cp' => 100]),
            $this->deleteJson($this->url("ledger/{$entry}")),
        ];

        // Not the player whose purse it is, and not the DM either.
        $this->campaign->forceFill(['assigned_dungeon_master' => $this->other->id])->save();
        foreach ([$this->player, $this->other] as $user) {
            Sanctum::actingAs($user);
            foreach ($calls() as $response) {
                $response->assertForbidden();
            }
        }
        $this->assertSame([0, 1500], $this->money());

        // The DM still moves items around, and hands out loot and gold through the log.
        $this->postJson("/api/v1/inventory/{$ruby}/move", ['character_id' => $this->hero->id, 'quantity' => 1])->assertNoContent();
        $this->log('looted', ['loot' => [['name' => 'Rope']], 'gold_delta' => 1])->assertCreated();

        $this->campaign->members()->updateExistingPivot($this->player->id, ['is_story_writer' => true]);
        Sanctum::actingAs($this->player->fresh());
        foreach ($calls() as $response) {
            $this->assertContains($response->status(), [200, 201, 204], $response->content());
        }
    }

    public function test_the_money_of_a_finished_session_is_locked(): void
    {
        $this->campaign->members()->updateExistingPivot($this->other->id, ['is_story_writer' => true]);
        $this->postJson("/api/v1/game-sessions/{$this->session->session_id}/finish")->assertOk();
        $entry = ['amount_cp' => 100, 'session_id' => $this->session->session_id];

        Sanctum::actingAs($this->other); // a story writer
        $this->postJson($this->url('ledger'), $entry)->assertForbidden();
        Sanctum::actingAs($this->writer); // the admin
        $this->postJson($this->url('ledger'), $entry)->assertNoContent();
    }

    public function test_selling_from_the_inventory(): void
    {
        $gem = $this->postJson($this->url(), ['name' => 'Ruby', 'quantity' => 3, 'value_cp' => 5000, 'tags' => ['gem']])->json('data.id');
        $this->assertSame([0, 0], $this->money()); // having a gem is not having gold
        $this->postJson("/api/v1/inventory/{$gem}/sell", ['quantity' => 2, 'amount_cp' => 9000])->assertNoContent();
        $this->assertSame([9000, 0], $this->money());
        $this->assertSame(['party/bag/Ruby' => 1], $this->state());
    }
}
