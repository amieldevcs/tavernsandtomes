<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndClassFeature;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /rules/races and /rules/classes: the lists behind the character-creation pickers.
class RulesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_races_lists_only_pickable_races_of_the_ruleset_sorted_by_name(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $dwarf = DndRace::factory()->notSelectable()->create(['race_name' => 'Dwarf', 'slug' => 'dwarf']);
        DndRace::factory()->create(['race_name' => 'Dwarf (Hill)', 'slug' => 'dwarf-hill', 'parent_race_id' => $dwarf->race_id]);
        DndRace::factory()->create(['race_name' => 'Aarakocra', 'slug' => 'aarakocra']);
        DndRace::factory()->create(['race_name' => 'Goliath', 'slug' => 'goliath', 'ruleset' => '2024']);

        $this->getJson('/api/v1/rules/races?ruleset=2014')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Aarakocra')
            ->assertJsonPath('data.1.name', 'Dwarf (Hill)')
            ->assertJsonPath('data.1.parent_id', $dwarf->race_id);
    }

    public function test_classes_come_with_their_own_subclasses(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $fighter = DndClass::factory()->create(['class_name' => 'Fighter', 'slug' => 'fighter']);
        $wizard = DndClass::factory()->create(['class_name' => 'Wizard', 'slug' => 'wizard']);
        DndSubclass::factory()->for($fighter, 'dndClass')->create(['subclass_name' => 'Eldritch Knight', 'slug' => 'eldritch-knight', 'caster_type' => 'third']);
        DndSubclass::factory()->for($fighter, 'dndClass')->create(['subclass_name' => 'Champion', 'slug' => 'champion']);
        DndSubclass::factory()->for($wizard, 'dndClass')->create(['subclass_name' => 'Evocation', 'slug' => 'evocation']);

        $this->getJson('/api/v1/rules/classes?ruleset=2014')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Fighter')
            ->assertJsonPath('data.0.subclasses.0.name', 'Champion')
            ->assertJsonPath('data.0.subclasses.1.name', 'Eldritch Knight')
            ->assertJsonPath('data.0.subclasses.1.caster_type', 'third')
            ->assertJsonCount(1, 'data.1.subclasses');
    }

    // The class picker shows each class's description, its level 1 features, and the chosen
    // subclass's description.
    public function test_classes_include_descriptions_and_only_level_1_features(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $fighter = DndClass::factory()->create(['class_name' => 'Fighter', 'slug' => 'fighter', 'description' => 'A master of arms.']);
        DndSubclass::factory()->for($fighter, 'dndClass')->create(['subclass_name' => 'Champion', 'slug' => 'champion', 'description' => 'Raw physical power.']);
        foreach ([['Fighting Style', 1], ['Second Wind', 1], ['Action Surge', 2]] as [$name, $level]) {
            DndClassFeature::create([
                'class_id' => $fighter->class_id, 'feature_name' => $name,
                'class_level' => $level, 'description' => "{$name} text.",
            ]);
        }

        $this->getJson('/api/v1/rules/classes?ruleset=2014')
            ->assertOk()
            ->assertJsonPath('data.0.description', 'A master of arms.')
            ->assertJsonPath('data.0.subclasses.0.description', 'Raw physical power.')
            ->assertJsonCount(2, 'data.0.level_1_features')
            ->assertJsonPath('data.0.level_1_features.0.name', 'Fighting Style')
            ->assertJsonPath('data.0.level_1_features.1.name', 'Second Wind')
            ->assertJsonPath('data.0.level_1_features.1.level', 1);
    }

    public function test_ruleset_is_required_and_checked(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/rules/races')->assertJsonValidationErrors('ruleset');
        $this->getJson('/api/v1/rules/classes?ruleset=3.5')->assertJsonValidationErrors('ruleset');
    }

    public function test_guests_cannot_read_the_lists(): void
    {
        $this->getJson('/api/v1/rules/races?ruleset=2014')->assertUnauthorized();
    }
}
