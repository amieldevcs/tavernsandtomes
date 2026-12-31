<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndCondition;
use App\Models\Rules\DndEquipmentPack;
use App\Models\Rules\DndItem;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSpell;
use App\Models\Rules\RulesOverride;
use App\Models\User;
use App\Services\Dnd\ItemCorrections;
use App\Services\Inventory\CampaignCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

// Changing the global compendium in the admin panel, and that a sync never undoes it.
class AdminCompendiumTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://www.dnd5eapi.co/api';

    private User $dev;

    private DndItem $sword;

    private DndSpell $spell;

    private DndCondition $condition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.dnd.root_url' => self::API]);
        Http::preventStrayRequests();
        // items.csv is about items these tests don't have.
        $corrections = new ItemCorrections;
        $corrections->path = '';
        $this->app->instance(ItemCorrections::class, $corrections);

        $this->dev = User::factory()->create();
        $this->dev->forceFill(['is_dev_user' => true])->save();

        $this->sword = DndItem::create(['ruleset' => '2014', 'slug' => 'longsword', 'item_name' => 'Longsword', 'kind' => 'weapon',
            'category' => 'weapon', 'cost_cp' => 1500, 'weight' => 3])->refresh();
        $this->sword->weaponStats()->create(['weapon_class' => 'martial', 'range_type' => 'melee', 'damage_dice' => '1d8']);
        $this->spell = DndSpell::create(['ruleset' => '2014', 'slug' => 'fireball', 'spell_name' => 'Fireball', 'level' => 3, 'school' => 'Evocation',
            'casting_time' => '1 action', 'range' => '150 feet', 'components' => 'V, S, M', 'duration' => 'Instantaneous', 'description' => 'Boom.']);
        $this->condition = DndCondition::create(['ruleset' => '2014', 'slug' => 'blinded', 'condition_name' => 'Blinded', 'description' => 'Old']);

        $this->actingAs($this->dev);
    }

    // What the API says about the longsword and blinded, for a sync.
    private function fakeApi(int $gold = 15): void
    {
        Http::fake([
            self::API.'/2014/equipment' => Http::response(['results' => [['index' => 'longsword']]]),
            self::API.'/2014/equipment/longsword' => Http::response(['index' => 'longsword', 'name' => 'Longsword',
                'equipment_categories' => [['index' => 'weapon'], ['index' => 'martial-weapons'], ['index' => 'melee-weapons']],
                'damage' => ['damage_dice' => '1d8'], 'cost' => ['quantity' => $gold, 'unit' => 'gp'], 'weight' => 3]),
            self::API.'/2014/magic-items' => Http::response(['results' => []]),
            self::API.'/2014/conditions' => Http::response(['results' => [['index' => 'blinded']]]),
            self::API.'/2014/conditions/blinded' => Http::response(['index' => 'blinded', 'name' => 'Blinded', 'desc' => ['From the API']]),
        ]);
    }

    private function character(): Character
    {
        $campaign = Campaign::create(['campaign_name' => 'C', 'description' => 'D', 'created_by' => $this->dev->id])->refresh();

        return Character::forceCreate(['character_name' => 'Hero', 'user_id' => $this->dev->id, 'campaign_id' => $campaign->campaign_id,
            'race_id' => DndRace::factory()->create(['ruleset' => '2014'])->race_id,
            'class_id' => DndClass::factory()->create(['ruleset' => '2014'])->class_id, 'alignment' => 'Neutral']);
    }

    public function test_only_dev_users_can_change_the_compendium_or_run_commands(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['get' => 'compendium/items', 'patch' => "compendium/items/{$this->sword->item_id}", 'delete' => "compendium/items/{$this->sword->item_id}",
            'post' => 'commands'] as $method => $url) {
            $this->{$method}("/dev_admin/{$url}")->assertRedirect('/dev_admin/login');
        }
        $this->postJson('/dev_admin/commands', ['command' => 'seed'])->assertUnauthorized();
        $this->assertModelExists($this->sword);
    }

    public function test_the_lists(): void
    {
        $this->patch("/dev_admin/compendium/items/{$this->sword->item_id}", ['cost_cp' => 10]);

        $this->get('/dev_admin/compendium/items?group=weapon&ruleset=2014&edited=yes&search=long&sort=cost_cp')->assertOk()
            ->assertInertia(fn (Page $p) => $p->component('Compendium/Index')->has('rows.data', 1)
                ->where('rows.data.0.values.cost_cp', 10)->where('rows.data.0.values.weapon_damage_dice', '1d8')
                ->missing('rows.data.0.values.armor_base_ac')
                ->where('rows.data.0.original.cost_cp', 1500)->where('rows.data.0.is_edited', true));
        $this->get('/dev_admin/compendium/items?ruleset=2024')->assertInertia(fn (Page $p) => $p->has('rows.data', 0));
        $this->get('/dev_admin/compendium/spells?group=Evocation&sort=level')->assertInertia(fn (Page $p) => $p->has('rows.data', 1));
        $this->get('/dev_admin/compendium/spells?edited=yes')->assertInertia(fn (Page $p) => $p->has('rows.data', 0));
        $this->get('/dev_admin/compendium/conditions')->assertInertia(fn (Page $p) => $p->has('rows.data', 1));
        $this->get('/dev_admin/commands')->assertOk()->assertInertia(fn (Page $p) => $p->component('Commands')->where('edits', 1));
        $this->get('/dev_admin/compendium/users')->assertNotFound();
    }

    public function test_an_edit_survives_a_sync_and_can_be_undone(): void
    {
        $url = "/dev_admin/compendium/items/{$this->sword->item_id}";
        // weight is sent but not changed: "3.00" in the database is the same as 3.
        $this->patch($url, ['item_name' => 'Long Sword', 'weight' => 3, 'weapon_damage_dice' => '1d10'])->assertSessionHasNoErrors();
        $override = RulesOverride::sole();
        $this->assertEquals(['item_name' => 'Long Sword', 'weapon_damage_dice' => '1d10'], $override->changes);
        $this->assertSame($this->dev->id, $override->edited_by);

        $this->fakeApi(gold: 20);
        $this->artisan('dnd:sync-rules', ['--ruleset' => ['2014'], '--only' => ['items']])->assertSuccessful();
        $this->sword->refresh()->load('weaponStats');
        $this->assertSame('Long Sword', $this->sword->item_name);
        $this->assertSame('1d10', $this->sword->weaponStats->damage_dice);
        // A field nobody edited does follow the rules.
        $this->assertSame(2000, $this->sword->cost_cp);

        $this->post("{$url}/reset")->assertSessionHasNoErrors();
        $this->sword->refresh()->load('weaponStats');
        $this->assertSame('Longsword', $this->sword->item_name);
        $this->assertSame('1d8', $this->sword->weaponStats->damage_dice);
        $this->assertSame(0, RulesOverride::count());
    }

    public function test_changing_a_field_back_by_hand_is_no_edit_any_more(): void
    {
        $url = "/dev_admin/compendium/spells/{$this->spell->spell_id}";
        $this->patch($url, ['level' => 4]);
        $this->patch($url, ['level' => 5]);
        $this->assertSame(['level' => 3], RulesOverride::sole()->original);
        $this->patch($url, ['level' => 3]);
        $this->assertSame(0, RulesOverride::count());
    }

    public function test_undo_goes_back_to_the_newest_rules(): void
    {
        $url = "/dev_admin/compendium/conditions/{$this->condition->condition_id}";
        $this->patch($url, ['description' => 'Mine']);
        $this->fakeApi();
        $this->artisan('dnd:sync-rules', ['--ruleset' => ['2014'], '--only' => ['conditions']])->assertSuccessful();
        $this->assertSame('Mine', $this->condition->refresh()->description);
        $this->post("{$url}/reset");
        $this->assertSame('From the API', $this->condition->refresh()->description);
    }

    public function test_wrong_values_are_refused(): void
    {
        $this->patch("/dev_admin/compendium/spells/{$this->spell->spell_id}", ['level' => 12, 'spell_name' => '', 'school' => 'Cooking'])
            ->assertSessionHasErrors(['level', 'spell_name', 'school']);
        $this->patch("/dev_admin/compendium/items/{$this->sword->item_id}", ['weapon_damage_dice' => 'lots', 'slug' => 'x'])
            ->assertSessionHasErrors('weapon_damage_dice');
        $this->assertSame(0, RulesOverride::count());
        $this->patch('/dev_admin/compendium/items/999999', ['cost_cp' => 1])->assertNotFound();
    }

    public function test_a_deleted_row_stays_away_after_a_sync_until_it_is_brought_back(): void
    {
        $this->delete("/dev_admin/compendium/conditions/{$this->condition->condition_id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($this->condition);
        $this->get('/dev_admin/compendium/conditions')->assertInertia(fn (Page $p) => $p->has('rows.data', 0)->where('deleted.0.name', 'Blinded'));

        $this->fakeApi();
        $sync = fn () => $this->artisan('dnd:sync-rules', ['--ruleset' => ['2014'], '--only' => ['conditions']])->assertSuccessful();
        $sync()->run();
        $this->assertSame(0, DndCondition::count());

        $this->delete('/dev_admin/compendium/deleted/'.RulesOverride::sole()->id)->assertRedirect()->assertSessionHas('status');
        $sync()->run();
        $this->assertSame(1, DndCondition::count());
    }

    public function test_something_in_use_cannot_be_deleted(): void
    {
        $hero = $this->character();
        $sword = "/dev_admin/compendium/items/{$this->sword->item_id}";
        $spell = "/dev_admin/compendium/spells/{$this->spell->spell_id}";

        $owned = $hero->items()->create(['item_id' => $this->sword->item_id]);
        $this->delete($sword)->assertSessionHasErrors('delete');
        $owned->delete();

        // Deleting it would take the campaign's own version along.
        $own = (new CampaignCatalog($hero->campaign))->update($this->sword, ['item_name' => 'My Sword']);
        $this->delete($sword)->assertSessionHasErrors('delete');
        // That version isn't part of the global compendium.
        $this->delete("/dev_admin/compendium/items/{$own->item_id}")->assertNotFound();
        $own->delete();

        $pack = DndEquipmentPack::create(['ruleset' => '2014', 'slug' => 'p', 'pack_name' => 'P', 'items' => ['longsword*2']]);
        $this->delete($sword)->assertSessionHasErrors('delete');
        $pack->update(['items' => ['longsword-of-doom']]);
        $this->delete($sword)->assertSessionHasNoErrors();

        // A character's picked spells would silently disappear with it.
        $hero->spells()->forceCreate(['character_id' => $hero->id, 'class_id' => $hero->class_id, 'spell_id' => $this->spell->spell_id]);
        $this->delete($spell)->assertSessionHasErrors('delete');
        $hero->spells()->delete();
        $this->delete($spell)->assertSessionHasNoErrors();
    }

    public function test_commands_run_one_step_at_a_time(): void
    {
        $this->fakeApi();
        $step = ['command' => 'sync', 'dataset' => 'conditions', 'ruleset' => '2014'];
        $this->postJson('/dev_admin/commands', $step)->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('From the API', $this->condition->refresh()->description);

        $this->postJson('/dev_admin/commands', ['command' => 'seed'])->assertOk()->assertJson(['ok' => true]);
        $this->assertGreaterThan(10, DndClass::count());

        // Nothing outside the list, however it's written.
        $this->postJson('/dev_admin/commands', ['command' => 'migrate:fresh'])->assertUnprocessable();
        $this->postJson('/dev_admin/commands', ['dataset' => 'users'] + $step)->assertUnprocessable();

        $lock = Cache::lock('admin-rules-command', 60);
        $lock->get();
        $this->postJson('/dev_admin/commands', $step)->assertConflict();
        $lock->release();

        // The API is down: a message, and the lock is free again.
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 500)]);
        $this->postJson('/dev_admin/commands', $step)->assertOk()->assertJson(['ok' => false]);
        $this->assertTrue(Cache::lock('admin-rules-command', 1)->get());
    }
}
