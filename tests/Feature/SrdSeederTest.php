<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\SrdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SrdSeederTest extends TestCase
{
    use RefreshDatabase;

    // Row counts the seeder must produce, read straight from the JSON files so the test
    // keeps passing when the data is regenerated, and fails if the seeder drops anything.
    private function expectedCounts(): array
    {
        $counts = array_fill_keys(['classes', 'subclasses', 'class_features', 'subclass_features',
            'races', 'race_features', 'backgrounds'], 0);

        foreach (SrdSeeder::RULESETS as $ruleset) {
            $data = json_decode(file_get_contents(database_path("data/srd/{$ruleset}.json")), true);
            $counts['classes'] += count($data['classes']);
            $counts['races'] += count($data['races']);
            $counts['backgrounds'] += count($data['backgrounds']);
            foreach ($data['classes'] as $c) {
                $counts['class_features'] += count($c['features']);
                $counts['subclasses'] += count($c['subclasses']);
                foreach ($c['subclasses'] as $s) {
                    $counts['subclass_features'] += count($s['features']);
                }
            }
            foreach ($data['races'] as $r) {
                $counts['race_features'] += count($r['features']);
            }
        }

        return $counts;
    }

    private function actualCounts(): array
    {
        return [
            'classes' => DB::table('dnd_classes')->count(),
            'subclasses' => DB::table('dnd_subclasses')->count(),
            'class_features' => DB::table('dnd_class_features')->count(),
            'subclass_features' => DB::table('dnd_subclass_features')->count(),
            'races' => DB::table('dnd_races')->count(),
            'race_features' => DB::table('dnd_race_features')->count(),
            'backgrounds' => DB::table('dnd_backgrounds')->count(),
        ];
    }

    public function test_it_seeds_every_row_of_both_rulesets(): void
    {
        $this->seed(SrdSeeder::class);

        $this->assertSame($this->expectedCounts(), $this->actualCounts());
        // The SRD has the 12 core classes in each ruleset.
        $this->assertSame(12, DB::table('dnd_classes')->where('ruleset', '2014')->count());
        $this->assertSame(12, DB::table('dnd_classes')->where('ruleset', '2024')->count());
    }

    public function test_running_it_twice_does_not_duplicate_or_renumber_rows(): void
    {
        $this->seed(SrdSeeder::class);
        $wizardId = DB::table('dnd_classes')->where(['ruleset' => '2014', 'slug' => 'wizard'])->value('class_id');

        $this->seed(SrdSeeder::class);

        $this->assertSame($this->expectedCounts(), $this->actualCounts());
        // upsert updated the existing row, so anything pointing at this id stays valid.
        $this->assertSame($wizardId, DB::table('dnd_classes')->where(['ruleset' => '2014', 'slug' => 'wizard'])->value('class_id'));
    }

    public function test_class_spellcasting_rules_are_correct(): void
    {
        $this->seed(SrdSeeder::class);

        $class = fn (string $ruleset, string $slug) => DB::table('dnd_classes')
            ->where(['ruleset' => $ruleset, 'slug' => $slug])->first();

        $wizard = $class('2014', 'wizard');
        $this->assertSame(6, $wizard->hit_die);
        $this->assertSame('full', $wizard->caster_type);
        $this->assertSame('int', $wizard->spellcasting_ability);
        $this->assertSame('prepared', $wizard->spell_preparation);
        $this->assertSame(2, $wizard->subclass_level);

        // Warlocks use Pact Magic, which doesn't share spell slots with other classes.
        $this->assertSame('pact', $class('2014', 'warlock')->caster_type);

        // Non-casters have no spellcasting data at all.
        $fighter = $class('2014', 'fighter');
        $this->assertSame('none', $fighter->caster_type);
        $this->assertNull($fighter->spellcasting_ability);
        $this->assertNull($fighter->spell_preparation);

        // The same class differs between rulesets: this is why ruleset is a column.
        $this->assertSame('known', $class('2014', 'ranger')->spell_preparation);
        $this->assertSame('prepared', $class('2024', 'ranger')->spell_preparation);
        $this->assertSame(1, $class('2014', 'cleric')->subclass_level);
        $this->assertSame(3, $class('2024', 'cleric')->subclass_level);
    }

    public function test_features_are_linked_to_the_right_class_subclass_and_race(): void
    {
        $this->seed(SrdSeeder::class);

        // Rage is a level 1 Barbarian feature.
        $this->assertDatabaseHas('dnd_class_features', [
            'class_id' => DB::table('dnd_classes')->where(['ruleset' => '2014', 'slug' => 'barbarian'])->value('class_id'),
            'feature_name' => 'Rage',
            'class_level' => 1,
        ]);

        // Improved Critical is the Champion's level 3 feature.
        $champion = DB::table('dnd_subclasses')
            ->join('dnd_classes', 'dnd_classes.class_id', '=', 'dnd_subclasses.class_id')
            ->where(['dnd_classes.ruleset' => '2014', 'dnd_subclasses.slug' => 'champion'])
            ->value('subclass_id');
        $this->assertDatabaseHas('dnd_subclass_features', [
            'subclass_id' => $champion,
            'feature_name' => 'Improved Critical',
            'subclass_level' => 3,
        ]);

        // Dwarves have Darkvision; the 2014 Acolyte background exists.
        $this->assertDatabaseHas('dnd_race_features', [
            'race_id' => DB::table('dnd_races')->where(['ruleset' => '2014', 'slug' => 'dwarf'])->value('race_id'),
            'feature_name' => 'Darkvision',
        ]);
        $this->assertDatabaseHas('dnd_backgrounds', ['ruleset' => '2014', 'slug' => 'acolyte']);
    }
}
