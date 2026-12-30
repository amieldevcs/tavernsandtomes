<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSpell;
use App\Models\Rules\DndSpellGrant;
use App\Models\Rules\DndSubclass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// The Spells page: GET/PUT/DELETE /characters/{character}/spells.
class CharacterSpellsTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private Character $character;

    protected function setUp(): void
    {
        parent::setUp();
        $this->player = User::factory()->create();
        Sanctum::actingAs($this->player);
        $campaignId = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'Test.'])
            ->assertCreated()->json('data.campaign_id');

        $this->character = Character::forceCreate([
            'character_name' => 'Elminster', 'user_id' => $this->player->id, 'campaign_id' => $campaignId,
            'race_id' => DndRace::factory()->create()->race_id, 'alignment' => 'Neutral Good',
            'class_id' => $this->makeClass('fighter', 'none', null, null)->class_id,
            'intelligence' => 16, 'wisdom' => 8, 'charisma' => 18,
        ]);
    }

    private function makeClass(string $slug, string $type, ?string $ability, ?string $preparation, string $ruleset = '2014'): DndClass
    {
        return DndClass::factory()->create([
            'slug' => $slug, 'class_name' => ucfirst($slug), 'ruleset' => $ruleset, 'hit_die' => 8,
            'caster_type' => $type, 'spellcasting_ability' => $ability, 'spell_preparation' => $preparation,
        ]);
    }

    private function subclass(DndClass $class, string $slug, array $casting = []): DndSubclass
    {
        return DndSubclass::factory()->for($class, 'dndClass')->create(['slug' => $slug, 'subclass_name' => ucfirst($slug), ...$casting]);
    }

    private function spell(string $slug, int $level, array $classes = [], array $more = []): DndSpell
    {
        $spell = DndSpell::create([
            'ruleset' => $classes[0]->ruleset ?? '2014', 'slug' => $slug, 'spell_name' => ucfirst($slug), 'level' => $level, 'school' => 'Evocation',
            'casting_time' => '1 action', 'range' => '60 feet', 'components' => 'V', 'duration' => 'Instantaneous', 'description' => 'Boom.', ...$more,
        ]);
        $spell->classes()->attach(array_map(fn (DndClass $c) => $c->class_id, $classes));

        return $spell;
    }

    private function become(DndClass $class, int $level, ?DndSubclass $subclass = null): void
    {
        $this->character->update(['class_id' => $class->class_id, 'subclass_id' => $subclass?->subclass_id, 'level' => $level]);
    }

    private function url(?DndSpell $spell = null): string
    {
        return "/api/v1/characters/{$this->character->id}/spells".($spell ? "/{$spell->spell_id}" : '');
    }

    private function pick(DndSpell $spell, DndClass $class, bool $prepared = false)
    {
        return $this->putJson($this->url($spell), ['class_id' => $class->class_id, 'is_prepared' => $prepared]);
    }

    private function slots(): array
    {
        return array_column($this->getJson($this->url())->assertOk()->json('data.slots'), 'total');
    }

    private function limit(string $key, int $class = 0): ?array
    {
        return collect($this->getJson($this->url())->json("data.classes.{$class}.limits"))->firstWhere('key', $key);
    }

    public function test_a_character_without_magic_has_no_casting_classes(): void
    {
        $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.classes', [])->assertJsonPath('data.slots', [])
            ->assertJsonPath('data.pact_slots', null)->assertJsonPath('spells', []);
    }

    public function test_save_dc_and_attack_come_from_the_casting_ability_and_the_level(): void
    {
        $this->become($this->makeClass('wizard', 'full', 'int', 'prepared'), 5);
        // 8 + 3 (proficiency at level 5) + 3 (INT 16)
        $this->getJson($this->url())->assertJsonPath('data.classes.0.save_dc', 14)->assertJsonPath('data.classes.0.attack_bonus', 6);

        $this->become($this->makeClass('cleric', 'full', 'wis', 'prepared'), 1);
        $this->getJson($this->url())->assertJsonPath('data.classes.0.save_dc', 9); // 8 + 2 - 1 (WIS 8)
    }

    public function test_slots_follow_the_kind_of_caster(): void
    {
        $wizard = $this->makeClass('wizard', 'full', 'int', 'prepared');
        $paladin = $this->makeClass('paladin', 'half', 'cha', 'prepared');
        $artificer = $this->makeClass('artificer', 'artificer', 'int', 'prepared');
        $fighter = $this->character->dndClass;
        $knight = $this->subclass($fighter, 'eldritch-knight', ['caster_type' => 'third', 'spellcasting_ability' => 'int', 'spell_preparation' => 'known']);

        foreach ([
            [$wizard, null, [1 => [2], 5 => [4, 3, 2], 20 => [4, 3, 3, 3, 3, 2, 2, 1, 1]]],
            [$paladin, null, [1 => [], 2 => [2], 5 => [4, 2], 13 => [4, 3, 3, 1], 20 => [4, 3, 3, 3, 2]]],
            [$artificer, null, [1 => [2], 5 => [4, 2]]],
            [$fighter, $knight, [2 => [], 3 => [2], 7 => [4, 2], 19 => [4, 3, 3, 1]]],
        ] as [$class, $subclass, $expected]) {
            foreach ($expected as $level => $slots) {
                $this->become($class, $level, $subclass);
                $this->assertSame($slots, $this->slots(), "{$class->slug} {$level}");
            }
        }

        // 2024 half casters start at level 1.
        $this->become($this->makeClass('ranger', 'half', 'wis', 'prepared', '2024'), 1);
        $this->assertSame([2], $this->slots());
    }

    public function test_a_warlock_has_pact_slots_and_a_mystic_arcanum(): void
    {
        $warlock = $this->makeClass('warlock', 'pact', 'cha', 'known');
        $this->become($warlock, 5);
        $this->getJson($this->url())->assertJsonPath('data.slots', [])
            ->assertJsonPath('data.pact_slots', ['level' => 3, 'total' => 2, 'used' => 0])
            ->assertJsonPath('data.classes.0.max_spell_level', 3);
        $sixth = $this->spell('eyebite', 6, [$warlock]);
        $another = $this->spell('mass-suggestion', 6, [$warlock]);
        $this->pick($sixth, $warlock)->assertUnprocessable();

        $this->become($warlock, 11);
        $this->getJson($this->url())->assertJsonPath('data.pact_slots', ['level' => 5, 'total' => 3, 'used' => 0]);
        $this->pick($sixth, $warlock)->assertOk();
        // One per level, and it isn't one of the spells known.
        $this->pick($another, $warlock)->assertUnprocessable()->assertJsonValidationErrors('spell');
        $this->assertSame(0, $this->limit('spells')['used']);
        $this->assertSame(1, $this->limit('arcanum-6')['used']);
    }

    public function test_multiclass_casters_share_slots_but_count_spells_on_their_own(): void
    {
        $wizard = $this->makeClass('wizard', 'full', 'int', 'prepared');
        $paladin = $this->makeClass('paladin', 'half', 'cha', 'prepared');
        $warlock = $this->makeClass('warlock', 'pact', 'cha', 'known');
        $this->become($wizard, 10);
        $this->character->multiclasses()->createMany([
            ['class_id' => $paladin->class_id, 'level' => 3], ['class_id' => $warlock->class_id, 'level' => 2],
        ]);

        // Wizard 5 + half of Paladin 3, rounded down = 6. The Warlock's slots stay apart.
        $this->assertSame([4, 3, 3], $this->slots());
        $this->getJson($this->url())->assertJsonPath('data.pact_slots', ['level' => 1, 'total' => 2, 'used' => 0])
            ->assertJsonPath('data.classes.0.max_spell_level', 3)->assertJsonPath('data.classes.1.max_spell_level', 1)
            // Proficiency from the total level (10 = +4), each class its own ability.
            ->assertJsonPath('data.classes.0.save_dc', 15)->assertJsonPath('data.classes.1.save_dc', 16);
        $this->assertSame(8, $this->limit('spells')['max']);
        $this->assertSame(5, $this->limit('spells', 1)['max']);

        // Paladin 3 next to a class that doesn't cast keeps the Paladin table (rounded up).
        $this->become($this->makeClass('monk', 'none', null, null), 8);
        $this->character->multiclasses()->where('class_id', $warlock->class_id)->delete();
        $this->assertSame([3], $this->slots());
    }

    public function test_a_known_caster_learns_from_its_own_list_up_to_the_limit(): void
    {
        $sorcerer = $this->makeClass('sorcerer', 'full', 'cha', 'known');
        $druid = $this->makeClass('druid', 'full', 'wis', 'prepared');
        $this->become($sorcerer, 1); // 2 spells, 4 cantrips
        [$a, $b, $c] = array_map(fn (string $s) => $this->spell($s, 1, [$sorcerer]), ['shield', 'sleep', 'jump']);
        $cantrip = $this->spell('light', 0, [$sorcerer]);

        $this->pick($a, $sorcerer)->assertOk()->assertJsonPath('data.classes.0.picks', [['spell_id' => $a->spell_id, 'is_prepared' => true]]);
        $this->pick($cantrip, $sorcerer)->assertOk();
        $this->pick($b, $sorcerer)->assertOk();
        $this->pick($c, $sorcerer)->assertUnprocessable()->assertJsonValidationErrors('spell');
        $this->assertSame(['key' => 'cantrips', 'label' => 'Cantrips known', 'max' => 4, 'used' => 1], $this->limit('cantrips'));

        $this->deleteJson($this->url($a).'?class_id='.$sorcerer->class_id)->assertOk();
        $this->pick($c, $sorcerer)->assertOk();

        $this->pick($this->spell('goodberry', 1, [$druid]), $sorcerer)->assertUnprocessable(); // other list
        $this->pick($this->spell('fireball', 3, [$sorcerer]), $sorcerer)->assertUnprocessable(); // too high
        $this->pick($a, $druid)->assertUnprocessable()->assertJsonValidationErrors('class_id'); // not a class of theirs
        $this->assertSame(3, $this->character->spells()->count());
    }

    public function test_a_wizard_writes_any_number_in_the_book_and_prepares_some(): void
    {
        $wizard = $this->makeClass('wizard', 'full', 'int', 'prepared');
        $this->become($wizard, 1); // prepares INT 3 + 1 = 4
        $spells = array_map(fn (int $n) => $this->spell("spell-{$n}", 1, [$wizard]), range(1, 5));
        foreach ($spells as $spell) {
            $this->pick($spell, $wizard)->assertOk();
        }
        $this->assertSame([5, 0], [$this->limit('spellbook')['used'], $this->limit('spells')['used']]);

        foreach (array_slice($spells, 0, 4) as $spell) {
            $this->pick($spell, $wizard, true)->assertOk();
        }
        $this->pick($spells[4], $wizard, true)->assertUnprocessable();
        $this->pick($spells[0], $wizard, false)->assertOk();
        $this->pick($spells[4], $wizard, true)->assertOk();
        $this->assertSame([5, 4], [$this->limit('spellbook')['used'], $this->limit('spells')['used']]);
    }

    public function test_subclass_spells_come_by_level_and_never_count(): void
    {
        $paladin = $this->makeClass('paladin', 'half', 'cha', 'prepared');
        $oath = $this->subclass($paladin, 'redemption');
        $sleep = $this->spell('sleep', 1, [$paladin]);
        $hold = $this->spell('hold-person', 2);
        foreach ([[$sleep, 3], [$hold, 5]] as [$spell, $level]) {
            DndSpellGrant::create(['subclass_id' => $oath->subclass_id, 'spell_id' => $spell->spell_id, 'class_level' => $level, 'kind' => 'prepared']);
        }

        $this->become($paladin, 2, $oath);
        $this->getJson($this->url())->assertJsonPath('data.classes.0.gained', []);
        $this->pick($sleep, $paladin)->assertOk();

        // From level 3 the oath gives it, so the earlier pick no longer takes up a place.
        $this->become($paladin, 3, $oath);
        $response = $this->getJson($this->url())->assertJsonPath('data.classes.0.gained', [['spell_id' => $sleep->spell_id, 'class_level' => 3]])
            ->assertJsonPath('data.classes.0.picks', [])
            ->assertJsonPath('spells.0.subclasses', ['Redemption (Paladin)']);
        $this->assertNotContains($sleep->spell_id, $response->json('data.classes.0.options'));
        $this->assertSame(0, $this->limit('spells')['used']);

        $this->become($paladin, 5, $oath);
        $this->getJson($this->url())->assertJsonCount(2, 'data.classes.0.gained');
    }

    public function test_patron_spells_only_make_the_warlock_list_longer(): void
    {
        $warlock = $this->makeClass('warlock', 'pact', 'cha', 'known');
        $fiend = $this->subclass($warlock, 'fiend');
        $command = $this->spell('command', 1);
        DndSpellGrant::create(['subclass_id' => $fiend->subclass_id, 'spell_id' => $command->spell_id, 'class_level' => 1, 'kind' => 'expanded']);

        $this->become($warlock, 1);
        $this->pick($command, $warlock)->assertUnprocessable();
        $this->become($warlock, 1, $fiend);
        $this->getJson($this->url())->assertJsonPath('data.classes.0.expanded', [$command->spell_id])->assertJsonPath('data.classes.0.gained', []);
        $this->pick($command, $warlock)->assertOk();
        $this->assertSame(1, $this->limit('spells')['used']);
    }

    public function test_a_land_druid_chooses_which_circle_spells_come(): void
    {
        $druid = $this->makeClass('druid', 'full', 'wis', 'prepared');
        $land = $this->subclass($druid, 'land');
        [$cold, $sand] = [$this->spell('slow', 3), $this->spell('blur', 2)];
        foreach ([[$cold, 'arctic'], [$sand, 'desert']] as [$spell, $variant]) {
            DndSpellGrant::create(['subclass_id' => $land->subclass_id, 'spell_id' => $spell->spell_id, 'class_level' => 5, 'kind' => 'prepared', 'variant' => $variant]);
        }
        $this->become($druid, 5, $land);
        $url = "/api/v1/characters/{$this->character->id}/spell-variant";

        $this->getJson($this->url())->assertJsonPath('data.classes.0.variants', ['chosen' => null, 'options' => ['arctic', 'desert']])
            ->assertJsonPath('data.classes.0.gained', []);
        $this->putJson($url, ['class_id' => $druid->class_id, 'variant' => 'swamp'])->assertUnprocessable();
        $this->putJson($url, ['class_id' => $druid->class_id, 'variant' => 'desert'])->assertOk()
            ->assertJsonPath('data.classes.0.gained', [['spell_id' => $sand->spell_id, 'class_level' => 5]]);
    }

    public function test_an_eldritch_knight_keeps_to_two_schools_with_one_exception(): void
    {
        $wizard = $this->makeClass('wizard', 'full', 'int', 'prepared');
        $fighter = $this->character->dndClass;
        $this->become($fighter, 3, $this->subclass($fighter, 'eldritch-knight', ['caster_type' => 'third', 'spellcasting_ability' => 'int', 'spell_preparation' => 'known']));

        $this->pick($this->spell('sleep', 1, [$wizard], ['school' => 'Enchantment']), $fighter)->assertOk();
        $this->pick($this->spell('jump', 1, [$wizard], ['school' => 'Transmutation']), $fighter)->assertUnprocessable();
        $this->pick($this->spell('magic-missile', 1, [$wizard]), $fighter)->assertOk();
    }

    public function test_magical_secrets_let_a_bard_take_two_from_any_list(): void
    {
        $bard = $this->makeClass('bard', 'full', 'cha', 'known');
        $wizard = $this->makeClass('wizard', 'full', 'int', 'prepared');
        [$a, $b, $c] = array_map(fn (string $s) => $this->spell($s, 3, [$wizard]), ['fireball', 'fly', 'haste']);

        $this->become($bard, 9);
        $this->pick($a, $bard)->assertUnprocessable();
        $this->become($bard, 10);
        $this->pick($a, $bard)->assertOk();
        $this->pick($b, $bard)->assertOk();
        $this->pick($c, $bard)->assertUnprocessable();
        // College of Lore has two more, and room for them.
        $this->become($bard, 10, $this->subclass($bard, 'lore'));
        $this->pick($c, $bard)->assertOk();
        $this->assertSame(16, $this->limit('spells')['max']);
    }

    public function test_the_party_can_look_but_only_the_player_changes_spells(): void
    {
        $wizard = $this->makeClass('wizard', 'full', 'int', 'prepared');
        $this->become($wizard, 1);
        $spell = $this->spell('shield', 1, [$wizard]);
        $member = User::factory()->create();
        Campaign::findOrFail($this->character->campaign_id)->addMember($member);

        Sanctum::actingAs($member);
        $this->getJson($this->url())->assertOk();
        $this->pick($spell, $wizard)->assertForbidden();
        $this->deleteJson($this->url($spell).'?class_id='.$wizard->class_id)->assertForbidden();
        $this->putJson("/api/v1/characters/{$this->character->id}/spell-variant", ['class_id' => 1, 'variant' => 'x'])->assertForbidden();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson($this->url())->assertForbidden();
    }

    public function test_used_slots_are_kept_until_they_are_restored(): void
    {
        $this->become($this->makeClass('wizard', 'full', 'int', 'prepared'), 5); // 4, 3 and 2 slots
        $url = "/api/v1/characters/{$this->character->id}/spell-slots";
        $used = fn () => array_column($this->getJson($this->url())->json('data.slots'), 'used');
        $this->assertSame([0, 0, 0], $used());

        $this->putJson($url, ['level' => 1, 'used' => 3])->assertOk()->assertJsonPath('data.slots.0.used', 3);
        $this->putJson($url, ['level' => 3, 'used' => 2])->assertOk();
        $this->assertSame([3, 0, 2], $used());
        $this->putJson($url, ['level' => 1, 'used' => 1])->assertOk();
        $this->assertSame([1, 0, 2], $used());

        // More than there are, or a level without slots.
        $this->putJson($url, ['level' => 3, 'used' => 3])->assertJsonValidationErrorFor('used');
        $this->putJson($url, ['level' => 4, 'used' => 1])->assertJsonValidationErrorFor('used');
        $this->putJson($url, ['level' => 1, 'pact' => true, 'used' => 1])->assertJsonValidationErrorFor('used');
        $this->putJson($url, ['level' => 1, 'used' => -1])->assertJsonValidationErrorFor('used');

        $this->deleteJson($url)->assertOk()->assertJsonPath('data.slots.0.used', 0);
        $this->assertSame([0, 0, 0], $used());
    }

    public function test_pact_slots_are_used_apart_from_the_others(): void
    {
        $this->become($this->makeClass('warlock', 'pact', 'cha', 'known'), 5); // two slots of level 3
        $url = "/api/v1/characters/{$this->character->id}/spell-slots";

        $this->putJson($url, ['level' => 3, 'pact' => true, 'used' => 1])->assertOk()
            ->assertJsonPath('data.pact_slots', ['level' => 3, 'total' => 2, 'used' => 1]);
        $this->putJson($url, ['level' => 3, 'used' => 1])->assertJsonValidationErrorFor('used');
    }

    public function test_only_the_player_uses_the_slots(): void
    {
        $this->become($this->makeClass('wizard', 'full', 'int', 'prepared'), 5);
        $url = "/api/v1/characters/{$this->character->id}/spell-slots";

        Sanctum::actingAs(User::factory()->create());
        $this->putJson($url, ['level' => 1, 'used' => 1])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->assertNull($this->character->fresh()->spent_spell_slots);
    }
}
