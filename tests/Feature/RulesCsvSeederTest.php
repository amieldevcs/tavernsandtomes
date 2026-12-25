<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\RulesCsvSeeder;
use Database\Seeders\SrdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class RulesCsvSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        // Each test writes its own CSVs into a throwaway folder, so the real files in
        // database/data/rules never affect the tests.
        $this->dir = sys_get_temp_dir().'/rules-csv-'.uniqid();
        File::makeDirectory($this->dir);

        // The CSVs build on the SRD rows, like in the real seed order.
        $this->seed(SrdSeeder::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function csv(string $file, string $contents): void
    {
        File::put("{$this->dir}/{$file}", $contents);
    }

    private function runSeeder(): void
    {
        $seeder = new RulesCsvSeeder;
        $seeder->path = $this->dir;
        $seeder->run();
    }

    private function wizard2014(): object
    {
        return DB::table('dnd_classes')->where(['ruleset' => '2014', 'slug' => 'wizard'])->first();
    }

    public function test_it_adds_a_new_subclass_with_its_features(): void
    {
        // Made-up homebrew subclass: a "third" caster like the Eldritch Knight.
        $this->csv('subclasses.csv', <<<'CSV'
            ruleset,class_slug,slug,subclass_name,caster_type,spellcasting_ability,spell_preparation,description,source
            2014,fighter,spellblade,Spellblade,third,int,known,A fighter who weaves magic into steel.,Homebrew
            CSV);
        // The description is quoted and spans two lines, like a spreadsheet exports it.
        $this->csv('subclass_features.csv', <<<'CSV'
            ruleset,class_slug,subclass_slug,feature_name,subclass_level,description
            2014,fighter,spellblade,Arcane Edge,3,"You learn two cantrips.
            They count as fighter spells for you."
            CSV);

        $this->runSeeder();

        $subclass = DB::table('dnd_subclasses')->where('slug', 'spellblade')->first();
        $this->assertSame('third', $subclass->caster_type);
        $this->assertSame('int', $subclass->spellcasting_ability);
        $this->assertSame(
            DB::table('dnd_classes')->where(['ruleset' => '2014', 'slug' => 'fighter'])->value('class_id'),
            $subclass->class_id,
        );

        $feature = DB::table('dnd_subclass_features')->where('subclass_id', $subclass->subclass_id)->first();
        $this->assertSame('Arcane Edge', $feature->feature_name);
        $this->assertSame(3, $feature->subclass_level);
        $this->assertStringContainsString("\n", $feature->description);
    }

    public function test_empty_cells_keep_the_current_value_and_null_empties_it(): void
    {
        $this->csv('classes.csv', <<<'CSV'
            ruleset,slug,class_name,hit_die,subclass_level,caster_type,spellcasting_ability,spell_preparation,description,source
            2014,wizard,,,,,,,Scholarly magic-users who master spells through study.,
            2014,ranger,,,,,,NULL,,
            CSV);

        $this->runSeeder();

        $wizard = $this->wizard2014();
        $this->assertSame('Scholarly magic-users who master spells through study.', $wizard->description);
        // Blank cells didn't touch the SRD values.
        $this->assertSame('Wizard', $wizard->class_name);
        $this->assertSame(6, $wizard->hit_die);
        $this->assertSame('int', $wizard->spellcasting_ability);

        $this->assertNull(DB::table('dnd_classes')->where(['ruleset' => '2014', 'slug' => 'ranger'])->value('spell_preparation'));
    }

    public function test_running_it_twice_does_not_duplicate_rows(): void
    {
        $this->csv('races.csv', "ruleset,slug,race_name,description,source\n2014,kenku,Kenku,Bird folk.,Homebrew\n");
        $this->csv('race_features.csv', "ruleset,race_slug,feature_name,description\n2014,kenku,Mimicry,You can mimic sounds.\n");

        $this->runSeeder();
        $this->runSeeder();

        $this->assertSame(1, DB::table('dnd_races')->where('slug', 'kenku')->count());
        $this->assertSame(1, DB::table('dnd_race_features')->where('feature_name', 'Mimicry')->count());
    }

    public function test_subraces_link_to_their_parent_and_group_rows_can_be_hidden(): void
    {
        // "dwarf" comes from the SRD; the first line only hides it from the picker.
        $this->csv('races.csv', <<<'CSV'
            ruleset,slug,race_name,parent_slug,is_selectable,description,source
            2014,dwarf,,,0,,
            2014,dwarf-mountain,Dwarf (Mountain),dwarf,1,,
            CSV);

        $this->runSeeder();

        $dwarf = DB::table('dnd_races')->where(['ruleset' => '2014', 'slug' => 'dwarf'])->first();
        $this->assertFalse($dwarf->is_selectable);
        $this->assertSame('Dwarf', $dwarf->race_name); // blank cell kept the SRD name
        $this->assertSame($dwarf->race_id, DB::table('dnd_races')->where('slug', 'dwarf-mountain')->value('parent_race_id'));
    }

    public function test_a_bad_value_names_the_file_and_line(): void
    {
        $this->csv('classes.csv', <<<'CSV'
            ruleset,slug,class_name,hit_die,subclass_level,caster_type,spellcasting_ability,spell_preparation,description,source
            2014,blood-hunter,Blood Hunter,7,3,none,,,,Homebrew
            CSV);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('classes.csv line 2:');

        $this->runSeeder();
    }

    public function test_a_row_pointing_at_an_unknown_class_is_rejected(): void
    {
        $this->csv('class_features.csv', "ruleset,class_slug,feature_name,class_level,description\n2014,artificer,Magical Tinkering,1,Text.\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('class_features.csv line 2: unknown class "artificer"');

        $this->runSeeder();
    }

    public function test_one_bad_row_saves_nothing(): void
    {
        // Line 2 is fine, line 3 is missing its required description.
        $this->csv('backgrounds.csv', <<<'CSV'
            ruleset,slug,background_name,background_description,source
            2014,sailor,Sailor,You sailed on a seagoing vessel for years.,Homebrew
            2014,hermit,,,Homebrew
            CSV);

        try {
            $this->runSeeder();
            $this->fail('The seeder should have rejected line 3.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('backgrounds.csv line 3:', $e->getMessage());
        }

        // The transaction rolled back line 2 as well.
        $this->assertDatabaseMissing('dnd_backgrounds', ['slug' => 'sailor']);
    }

    public function test_tool_rows_name_a_class_or_a_race_and_only_known_tools(): void
    {
        $header = "ruleset,slug,class_slug,race_slug,applies_to,choose,tools\n";
        foreach ([
            '2014,x,bard,dwarf,always,1,instruments' => 'one of the two',
            '2014,x,,,always,1,instruments' => 'one of the two',
            '2014,x,bard,,always,1,kazoo' => 'unknown tool "kazoo"',
            '2014,x,bard,,sometimes,1,lute' => 'applies to',
            '2014,x,,ent,always,1,lute' => 'unknown race "ent"',
        ] as $row => $problem) {
            $this->csv('tool_proficiencies.csv', $header.$row);
            try {
                $this->runSeeder();
                $this->fail("Accepted: {$row}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('tool_proficiencies.csv line 2', $e->getMessage());
                $this->assertStringContainsString($problem, $e->getMessage());
            }
        }

        // Running twice updates the row instead of adding another.
        foreach ([1, 2] as $choose) {
            $this->csv('tool_proficiencies.csv', $header."2014,x,bard,,always,{$choose},lute drum");
            $this->runSeeder();
        }
        $row = DB::table('dnd_tool_grants')->sole();
        $this->assertSame([2, ['lute', 'drum']], [$row->choose, json_decode($row->tools)]);
    }
}
