<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Editing from the character sheet: PATCH /characters/{character}.
class UpdateCharacterTest extends TestCase
{
    use RefreshDatabase;

    private User $player;
    private User $partyMember;
    private Character $character;
    private DndRace $orc;
    private DndClass $paladin;
    private DndClass $wizard;
    private DndSubclass $redemption;
    private DndSubclass $evocation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orc = DndRace::factory()->create(['race_name' => 'Orc', 'slug' => 'orc']);
        $this->paladin = DndClass::factory()->create(['class_name' => 'Paladin', 'slug' => 'paladin', 'hit_die' => 10]);
        $this->wizard = DndClass::factory()->create(['class_name' => 'Wizard', 'slug' => 'wizard', 'hit_die' => 6]);
        $this->redemption = DndSubclass::factory()->for($this->paladin, 'dndClass')->create(['subclass_name' => 'Redemption', 'slug' => 'redemption']);
        $this->evocation = DndSubclass::factory()->for($this->wizard, 'dndClass')->create(['subclass_name' => 'Evocation', 'slug' => 'evocation']);
        $this->paladin->features()->createMany([
            ['feature_name' => 'Lay on Hands', 'class_level' => 1, 'description' => 'Heal.'],
            ['feature_name' => 'Divine Smite', 'class_level' => 2, 'description' => 'Smite.'],
        ]);

        $this->player = User::factory()->create();
        $this->partyMember = User::factory()->create();

        Sanctum::actingAs($this->player);
        $campaignId = $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'Test.'])
            ->assertCreated()->json('data.campaign_id');
        Campaign::findOrFail($campaignId)->addMember($this->partyMember);

        $this->character = Character::forceCreate([
            'character_name' => "Gor'thar",
            'user_id' => $this->player->id,
            'campaign_id' => $campaignId,
            'race_id' => $this->orc->race_id,
            'alignment' => 'Lawful Good',
            'class_id' => $this->paladin->class_id,
            'subclass_id' => $this->redemption->subclass_id,
        ]);
    }

    private function patchSheet(array $body)
    {
        return $this->patchJson("/api/v1/characters/{$this->character->id}", $body);
    }

    public function test_the_player_changes_the_record_and_gets_the_new_sheet(): void
    {
        $elf = DndRace::factory()->create(['race_name' => 'Elf', 'slug' => 'elf', 'description' => 'walking speed 35 ft.']);

        $this->patchSheet(['race_id' => $elf->race_id, 'alignment' => 'Chaotic Good', 'languages' => ['Common', 'Elvish']])
            ->assertOk()
            ->assertJsonPath('data.race.name', 'Elf')
            ->assertJsonPath('data.speed', 35)
            ->assertJsonPath('data.alignment', 'Chaotic Good')
            ->assertJsonPath('data.languages', ['Common', 'Elvish'])
            // Not sent, so not touched.
            ->assertJsonPath('data.character_class.name', 'Paladin')
            ->assertJsonPath('data.subclass.name', 'Redemption');
    }

    public function test_languages_are_null_until_set_and_can_go_back_to_the_races(): void
    {
        $this->getJson("/api/v1/characters/{$this->character->id}")->assertOk()->assertJsonPath('data.languages', null);
        $this->patchSheet(['languages' => []])->assertOk()->assertJsonPath('data.languages', []);
        $this->patchSheet(['languages' => null])->assertOk()->assertJsonPath('data.languages', null);
        $this->patchSheet(['languages' => ['Common', 'common']])->assertUnprocessable()->assertJsonValidationErrors('languages.1');
    }

    public function test_the_level_moves_the_proficiency_bonus_and_the_features(): void
    {
        foreach ([1 => 2, 4 => 2, 5 => 3, 9 => 4, 13 => 5, 17 => 6, 20 => 6] as $level => $bonus) {
            $this->patchSheet(['level' => $level])->assertOk()
                ->assertJsonPath('data.level', $level)
                ->assertJsonPath('data.proficiency_bonus', $bonus)
                ->assertJsonCount($level === 1 ? 1 : 2, 'data.class_features');
        }
        $this->patchSheet(['level' => 0])->assertUnprocessable();
        $this->patchSheet(['level' => 21])->assertUnprocessable();
    }

    public function test_a_new_class_drops_the_old_subclass(): void
    {
        $this->patchSheet(['class_id' => $this->wizard->class_id])->assertOk()
            ->assertJsonPath('data.character_class.name', 'Wizard')
            ->assertJsonPath('data.subclass', null);

        $this->patchSheet(['subclass_id' => $this->evocation->subclass_id])->assertOk()
            ->assertJsonPath('data.subclass.name', 'Evocation');
        $this->patchSheet(['subclass_id' => $this->redemption->subclass_id])
            ->assertUnprocessable()->assertJsonValidationErrors('subclass_id');
    }

    public function test_race_and_class_must_be_pickable_in_the_same_ruleset(): void
    {
        $group = DndRace::factory()->create(['slug' => 'dwarf', 'race_name' => 'Dwarf', 'is_selectable' => false]);
        $newRace = DndRace::factory()->create(['slug' => 'orc', 'race_name' => 'Orc', 'ruleset' => '2024']);
        $newClass = DndClass::factory()->create(['slug' => 'monk', 'class_name' => 'Monk', 'ruleset' => '2024']);

        $this->patchSheet(['race_id' => $group->race_id])->assertUnprocessable()->assertJsonValidationErrors('race_id');
        $this->patchSheet(['race_id' => $newRace->race_id])->assertUnprocessable()->assertJsonValidationErrors('race_id');
        $this->patchSheet(['class_id' => $newClass->class_id])->assertUnprocessable()->assertJsonValidationErrors('class_id');
    }

    public function test_the_player_changes_scores_and_proficiencies(): void
    {
        $this->patchSheet([
            'strength' => 26, 'wisdom' => 14,
            'saving_throw_proficiencies' => ['wis', 'cha'], 'saving_throw_expertise' => ['wis'],
            'skill_proficiencies' => ['athletics', 'perception'], 'skill_expertise' => ['athletics'],
        ])->assertOk()
            ->assertJsonPath('data.abilities.str', 26)
            ->assertJsonPath('data.abilities.wis', 14)
            ->assertJsonPath('data.abilities.dex', 10)
            ->assertJsonPath('data.saving_throw_expertise', ['wis'])
            ->assertJsonPath('data.skill_proficiencies', ['athletics', 'perception']);

        // Everything can be unlearned again.
        $this->patchSheet(['skill_proficiencies' => [], 'skill_expertise' => []])
            ->assertOk()->assertJsonPath('data.skill_expertise', []);
    }

    public function test_bad_scores_and_expertise_without_proficiency_are_refused(): void
    {
        $this->patchSheet(['strength' => 0])->assertUnprocessable()->assertJsonValidationErrors('strength');
        $this->patchSheet(['strength' => 31])->assertUnprocessable()->assertJsonValidationErrors('strength');
        $this->patchSheet(['skill_proficiencies' => ['stealth'], 'skill_expertise' => ['arcana']])
            ->assertUnprocessable()->assertJsonValidationErrors('skill_expertise.0');
        // One list of a pair alone could leave expertise on an unlearned skill.
        $this->patchSheet(['skill_proficiencies' => []])->assertUnprocessable()->assertJsonValidationErrors('skill_expertise');
        $this->patchSheet(['saving_throw_expertise' => ['str']])->assertUnprocessable();
    }

    public function test_a_multiclassed_character_gets_each_class_at_its_own_level(): void
    {
        $this->wizard->features()->createMany([
            ['feature_name' => 'Arcane Recovery', 'class_level' => 1, 'description' => 'Recover.'],
            ['feature_name' => 'Cantrip Formulas', 'class_level' => 3, 'description' => 'Swap.'],
        ]);

        // Level 5 in total: Paladin 3 / Wizard 2.
        $sheet = $this->patchSheet([
            'level' => 5,
            'multiclasses' => [['class_id' => $this->wizard->class_id, 'subclass_id' => $this->evocation->subclass_id, 'level' => 2]],
        ])->assertOk()
            ->assertJsonPath('data.level', 5)
            ->assertJsonPath('data.proficiency_bonus', 3) // from the total, not from one class
            ->json('data');

        $this->assertSame([['Paladin', 3, 10], ['Wizard', 2, 6]], array_map(fn ($c) => [$c['name'], $c['level'], $c['hit_die']], $sheet['classes']));
        $this->assertSame('Evocation', $sheet['classes'][1]['subclass']['name']);
        // Wizard 3's feature is not there, although the character is level 5.
        $this->assertSame(['Lay on Hands', 'Divine Smite', 'Arcane Recovery'], array_column($sheet['class_features'], 'name'));
        $this->assertSame('Wizard', $sheet['class_features'][2]['class_name']);

        $members = $this->getJson("/api/v1/campaigns/{$this->character->campaign_id}/members")->assertOk()->json('data');
        $this->assertSame('Paladin / Wizard', collect($members)->firstWhere('id', $this->player->id)['character']['class_name']);

        // Back to one class: its levels fall to the starting class.
        $this->patchSheet(['multiclasses' => []])->assertOk()
            ->assertJsonCount(1, 'data.classes')->assertJsonPath('data.classes.0.level', 5);
    }

    public function test_class_levels_must_fit_in_the_total(): void
    {
        $wizard = ['class_id' => $this->wizard->class_id, 'subclass_id' => null, 'level' => 2];

        $this->patchSheet(['level' => 2, 'multiclasses' => [$wizard]])->assertUnprocessable()->assertJsonValidationErrors('level');
        $this->patchSheet(['level' => 3, 'multiclasses' => [$wizard]])->assertOk();
        // Also when only one of the two is sent.
        $this->patchSheet(['level' => 2])->assertUnprocessable()->assertJsonValidationErrors('level');
        $this->patchSheet(['multiclasses' => [[...$wizard, 'level' => 3]]])->assertUnprocessable()->assertJsonValidationErrors('level');
    }

    public function test_a_class_can_only_be_taken_once_and_keeps_its_own_subclasses(): void
    {
        $row = fn (DndClass $class, ?int $subclass = null) => ['class_id' => $class->class_id, 'subclass_id' => $subclass, 'level' => 1];

        $this->patchSheet(['level' => 5, 'multiclasses' => [$row($this->paladin)]])
            ->assertUnprocessable()->assertJsonValidationErrors('class_id');
        $this->patchSheet(['level' => 5, 'multiclasses' => [$row($this->wizard), $row($this->wizard)]])
            ->assertUnprocessable()->assertJsonValidationErrors('multiclasses.0.class_id');
        $this->patchSheet(['level' => 5, 'multiclasses' => [$row($this->wizard, $this->redemption->subclass_id)]])
            ->assertUnprocessable()->assertJsonValidationErrors('multiclasses.0.subclass_id');
        $this->patchSheet(['level' => 5, 'multiclasses' => [['level' => 1]]])->assertUnprocessable();

        // Nor by changing the starting class into one already taken.
        $this->patchSheet(['level' => 5, 'multiclasses' => [$row($this->wizard)]])->assertOk();
        $this->patchSheet(['class_id' => $this->wizard->class_id])->assertUnprocessable()->assertJsonValidationErrors('class_id');
    }

    public function test_only_the_player_may_edit(): void
    {
        foreach ([$this->partyMember, User::factory()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->patchSheet(['level' => 20])->assertForbidden();
        }
        $this->assertSame(1, $this->character->fresh()->level);
    }

    public function test_computed_and_owner_fields_are_ignored(): void
    {
        $this->patchSheet(['proficiency_bonus' => 6, 'user_id' => $this->partyMember->id, 'alignment' => 'True Neutral'])
            ->assertOk()->assertJsonPath('data.proficiency_bonus', 2);
        $this->assertSame($this->player->id, $this->character->fresh()->user_id);
    }

    public function test_the_player_enters_the_rolled_maximum_up_to_the_highest_possible(): void
    {
        // Paladin 3 / Wizard 2, constitution +2. Standard: 12 + 8 + 8, then 6 + 6 = 40.
        // Highest: three times 10 + 2, then twice 6 + 2 = 52.
        $this->patchSheet(['level' => 5, 'constitution' => 14, 'multiclasses' => [['class_id' => $this->wizard->class_id, 'level' => 2]]])
            ->assertOk()
            ->assertJsonPath('data.max_hit_points', 40)
            ->assertJsonPath('data.highest_hit_points', 52);

        $this->patchSheet(['max_hit_points' => 52])->assertOk()->assertJsonPath('data.max_hit_points', 52);
        foreach ([53, 0, -5, 'many', 20.5] as $wrong) {
            $this->patchSheet(['max_hit_points' => $wrong])->assertUnprocessable()->assertJsonValidationErrors('max_hit_points');
        }

        // Cleared: back to the standard average.
        $this->patchSheet(['max_hit_points' => null])->assertOk()->assertJsonPath('data.max_hit_points', 40);
    }

    public function test_the_rolled_maximum_stays_when_levelling_and_is_capped_when_the_limit_drops(): void
    {
        $this->patchSheet(['level' => 3])->assertOk();
        $this->patchSheet(['max_hit_points' => 27])->assertOk();

        $this->patchSheet(['level' => 4])->assertOk()
            ->assertJsonPath('data.max_hit_points', 27)->assertJsonPath('data.highest_hit_points', 40);
        $this->patchSheet(['level' => 2])->assertOk()->assertJsonPath('data.max_hit_points', 20);
        $this->patchSheet(['level' => 3])->assertOk()->assertJsonPath('data.max_hit_points', 27);
    }

    public function test_a_level_gives_at_least_one_hit_point_even_with_the_worst_constitution(): void
    {
        // Constitution 1 is -5: a wizard's best d6 gives 1, the average of 4 would give -1.
        $this->patchSheet(['class_id' => $this->wizard->class_id, 'level' => 3, 'constitution' => 1])->assertOk()
            ->assertJsonPath('data.max_hit_points', 3)
            ->assertJsonPath('data.highest_hit_points', 3);
    }

    public function test_only_the_player_enters_the_maximum(): void
    {
        Sanctum::actingAs($this->partyMember);
        $this->patchSheet(['max_hit_points' => 5])->assertForbidden();
    }
}
