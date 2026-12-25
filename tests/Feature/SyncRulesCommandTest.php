<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndSpell;
use App\Services\Dnd\ItemCorrections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// php artisan dnd:sync-rules, with the dnd5eapi.co responses faked (tests never hit the network).
class SyncRulesCommandTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://www.dnd5eapi.co/api';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.dnd.root_url' => self::API]);

        // The classes spells link to (normally from the SRD seeder).
        foreach (['2014', '2024'] as $ruleset) {
            DndClass::factory()->create(['ruleset' => $ruleset, 'slug' => 'wizard', 'class_name' => 'Wizard']);
            DndClass::factory()->create(['ruleset' => $ruleset, 'slug' => 'sorcerer', 'class_name' => 'Sorcerer']);
        }

        // One of each, in each ruleset's real shape: 2014 uses lists ("desc": [...], "damage": [...]),
        // 2024 uses strings and a single damage object.
        // Items have their own test (SyncItemsCommandTest); here the API simply has none.
        $none = fn () => Http::response(['count' => 0, 'results' => []]);
        Http::fake([
            self::API.'/*/weapon-properties' => $none,
            self::API.'/*/weapon-mastery-properties' => $none,
            self::API.'/*/equipment' => $none,
            self::API.'/*/magic-items' => $none,
        ]);
        // items.csv is about items this fake API doesn't have, so point it at nothing.
        $corrections = new ItemCorrections;
        $corrections->path = '';
        $this->app->instance(ItemCorrections::class, $corrections);

        // Anything we forgot to fake fails, instead of quietly calling the real API.
        Http::preventStrayRequests();

        $list = fn (string $index, string $name) => ['count' => 1, 'results' => [['index' => $index, 'name' => $name]]];
        Http::fake([
            self::API.'/2014/damage-types' => Http::response($list('fire', 'Fire')),
            self::API.'/2014/damage-types/fire' => Http::response(['index' => 'fire', 'name' => 'Fire', 'desc' => ['Red dragons breathe fire.']]),
            self::API.'/2024/damage-types' => Http::response($list('fire', 'Fire')),
            self::API.'/2024/damage-types/fire' => Http::response(['index' => 'fire', 'name' => 'Fire', 'description' => 'Flames, unbearable heat']),

            self::API.'/2014/conditions' => Http::response($list('blinded', 'Blinded')),
            self::API.'/2014/conditions/blinded' => Http::response(['index' => 'blinded', 'name' => 'Blinded', 'desc' => ["- A blinded creature can't see.", '- Attacks against it have advantage.']]),
            self::API.'/2024/conditions' => Http::response($list('blinded', 'Blinded')),
            self::API.'/2024/conditions/blinded' => Http::response(['index' => 'blinded', 'name' => 'Blinded', 'description' => "**Can't See.** You can't see."]),

            self::API.'/2014/spells' => Http::response($list('fireball', 'Fireball')),
            self::API.'/2014/spells/fireball' => Http::response([
                'index' => 'fireball', 'name' => 'Fireball', 'level' => 3,
                'desc' => ['A bright streak flashes.', 'The fire spreads around corners.'],
                'higher_level' => ['+1d6 per slot level above 3rd.'],
                'range' => '150 feet', 'components' => ['V', 'S', 'M'], 'material' => 'Bat guano and sulfur.',
                'ritual' => false, 'duration' => 'Instantaneous', 'concentration' => false, 'casting_time' => '1 action',
                'damage' => [['damage_type' => ['index' => 'fire']]],
                'school' => ['index' => 'evocation', 'name' => 'Evocation'],
                'classes' => [['index' => 'sorcerer'], ['index' => 'wizard'], ['index' => 'not-seeded']],
            ]),
            self::API.'/2024/spells' => Http::response($list('fireball', 'Fireball')),
            self::API.'/2024/spells/fireball' => Http::response([
                'index' => 'fireball', 'name' => 'Fireball', 'level' => 3,
                'description' => 'A bright streak flashes from you.',
                'higher_level' => 'The damage increases by 1d6 for each spell slot level above 3.',
                'range' => '150 feet', 'components' => ['V', 'S', 'M'], 'material' => 'a ball of bat guano and sulfur',
                'ritual' => false, 'duration' => 'Instantaneous', 'concentration' => false,
                // 2024 reactions spell out their trigger: longer than 100 characters (Counterspell's is 136).
                'casting_time' => 'Reaction, which you take when you see a creature within 60 feet of yourself casting a spell with Verbal, Somatic, or Material components',
                'damage' => ['damage_type' => ['index' => 'fire']],
                'school' => ['index' => 'evocation', 'name' => 'Evocation'],
                'classes' => [['index' => 'wizard']],
            ]),
        ]);
    }

    private function spell(string $ruleset): DndSpell
    {
        return DndSpell::where(['ruleset' => $ruleset, 'slug' => 'fireball'])->firstOrFail();
    }

    public function test_it_imports_both_rulesets_and_normalises_their_shapes(): void
    {
        $this->artisan('dnd:sync-rules')->assertSuccessful();

        // 2014: lists joined into text, damage list -> damage type link.
        $spell = $this->spell('2014');
        $this->assertSame("A bright streak flashes.\nThe fire spreads around corners.", $spell->description);
        $this->assertSame('+1d6 per slot level above 3rd.', $spell->higher_level);
        $this->assertSame('V, S, M', $spell->components);
        $this->assertSame('Evocation', $spell->school);
        $this->assertSame('fire', $spell->damageType->slug);
        $this->assertSame('2014', $spell->damageType->ruleset);
        // "not-seeded" isn't a class we have: skipped, the other two are linked.
        $this->assertEqualsCanonicalizing(['sorcerer', 'wizard'], $spell->classes->pluck('slug')->all());

        // 2024: strings kept, single damage object understood, links stay inside 2024.
        $spell = $this->spell('2024');
        $this->assertSame('A bright streak flashes from you.', $spell->description);
        $this->assertStringStartsWith('Reaction, which you take', $spell->casting_time);
        $this->assertSame('2024', $spell->damageType->ruleset);
        $this->assertSame(['2024'], $spell->classes->pluck('ruleset')->unique()->values()->all());

        $this->assertDatabaseHas('dnd_conditions', ['ruleset' => '2014', 'slug' => 'blinded', 'source' => 'SRD 5.1']);
        $this->assertDatabaseHas('dnd_conditions', ['ruleset' => '2024', 'slug' => 'blinded', 'source' => 'SRD 5.2']);
        $this->assertSame(2, DB::table('dnd_damage_types')->count());
    }

    public function test_running_it_again_updates_instead_of_duplicating(): void
    {
        $this->artisan('dnd:sync-rules')->assertSuccessful();
        $id = $this->spell('2014')->spell_id;

        $this->artisan('dnd:sync-rules')->assertSuccessful();

        $this->assertSame(2, DndSpell::count());
        $this->assertSame($id, $this->spell('2014')->spell_id);
        $this->assertSame(3, DB::table('dnd_class_spells')->count()); // 2 (2014) + 1 (2024), not doubled
    }

    public function test_options_limit_the_ruleset_and_data_sets(): void
    {
        $this->artisan('dnd:sync-rules', ['--ruleset' => ['2024'], '--only' => ['conditions']])->assertSuccessful();

        $this->assertSame(1, DB::table('dnd_conditions')->count());
        $this->assertDatabaseHas('dnd_conditions', ['ruleset' => '2024']);
        $this->assertSame(0, DB::table('dnd_spells')->count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/2014/'));
    }

    public function test_unknown_options_fail_before_calling_the_api(): void
    {
        $this->artisan('dnd:sync-rules', ['--ruleset' => ['3.5']])->assertExitCode(2);
        $this->artisan('dnd:sync-rules', ['--only' => ['monsters']])->assertExitCode(2);

        Http::assertNothingSent();
    }
}
