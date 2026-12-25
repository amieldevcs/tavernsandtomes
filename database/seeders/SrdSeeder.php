<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the free D&D rules content (the SRD) into the global "dnd_" tables.
 *
 * The data lives in database/data/srd/{2014,2024}.json, one file per ruleset:
 *  - 2014.json = SRD 5.1 (2014 Player's Handbook rules)
 *  - 2024.json = SRD 5.2 (2024 Player's Handbook rules)
 * Both are CC BY 4.0, which requires attribution: the text is in each file's "license" key
 * and must be shown somewhere in the app (an About/Credits page) before going public.
 *
 * The files were generated from the open 5e-bits/5e-database project. Keeping them as plain
 * JSON in the repo (instead of calling an API at seed time) means seeding works offline, is
 * the same on every machine, and every change to the rules data shows up in a git diff.
 *
 * Why the query builder and upsert() instead of Eloquent models:
 *  - There are ~900 rows; upsert() writes a whole batch in one query.
 *  - upsert() is "insert, or update if the unique key already exists", so the seeder can run
 *    again (e.g. after fixing a typo in the JSON) without duplicating anything and without
 *    changing ids. That is why every table has a unique key like (ruleset, slug).
 */
class SrdSeeder extends Seeder
{
    // The rulesets to load; also the file names in database/data/srd.
    public const RULESETS = ['2014', '2024'];

    public function run(): void
    {
        foreach (self::RULESETS as $ruleset) {
            $data = json_decode(
                file_get_contents(database_path("data/srd/{$ruleset}.json")),
                true,
                flags: JSON_THROW_ON_ERROR, // a broken file should stop the seed loudly
            );

            // All or nothing per ruleset: a failure halfway leaves no half-seeded rules.
            DB::transaction(function () use ($data, $ruleset) {
                $this->seedClasses($ruleset, $data['source'], $data['classes']);
                $this->seedRaces($ruleset, $data['source'], $data['races']);
                $this->seedBackgrounds($ruleset, $data['source'], $data['backgrounds']);
            });

            $this->command?->info("SRD {$ruleset}: ".count($data['classes']).' classes, '
                .count($data['races']).' races, '.count($data['backgrounds']).' backgrounds.');
        }
    }

    private function seedClasses(string $ruleset, string $source, array $classes): void
    {
        $now = now();

        // 1. The classes themselves, matched on (ruleset, slug).
        DB::table('dnd_classes')->upsert(
            array_map(fn (array $c) => [
                'ruleset' => $ruleset,
                'slug' => $c['slug'],
                'class_name' => $c['name'],
                'description' => $c['description'],
                'hit_die' => $c['hit_die'],
                'subclass_level' => $c['subclass_level'],
                'caster_type' => $c['caster_type'],
                'spellcasting_ability' => $c['spellcasting_ability'],
                'spell_preparation' => $c['spell_preparation'],
                'source' => $source,
                'created_at' => $now,
                'updated_at' => $now,
            ], $classes),
            ['ruleset', 'slug'],
            // Columns to overwrite when the row already exists (everything but the key and created_at).
            ['class_name', 'description', 'hit_die', 'subclass_level', 'caster_type',
                'spellcasting_ability', 'spell_preparation', 'source', 'updated_at'],
        );

        // The child rows need the class ids the database just assigned: slug => class_id.
        $classIds = DB::table('dnd_classes')->where('ruleset', $ruleset)->pluck('class_id', 'slug');

        // 2. Class features and subclasses. Collected into flat arrays first so each table
        //    gets a single upsert instead of one query per class.
        $classFeatures = [];
        $subclasses = [];
        foreach ($classes as $c) {
            foreach ($c['features'] as $f) {
                $classFeatures[] = [
                    'class_id' => $classIds[$c['slug']],
                    'feature_name' => $f['name'],
                    'class_level' => $f['level'],
                    'description' => $f['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach ($c['subclasses'] as $s) {
                $subclasses[] = [
                    'class_id' => $classIds[$c['slug']],
                    'slug' => $s['slug'],
                    'subclass_name' => $s['name'],
                    'description' => $s['description'],
                    // No SRD subclass grants its own spellcasting (Eldritch Knight and Arcane
                    // Trickster aren't in the SRD), so these stay NULL = "same as the class".
                    'caster_type' => $s['caster_type'] ?? null,
                    'spellcasting_ability' => $s['spellcasting_ability'] ?? null,
                    'spell_preparation' => $s['spell_preparation'] ?? null,
                    'source' => $source,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('dnd_class_features')->upsert(
            $classFeatures,
            ['class_id', 'feature_name', 'class_level'],
            ['description', 'updated_at'],
        );

        DB::table('dnd_subclasses')->upsert(
            $subclasses,
            ['class_id', 'slug'],
            ['subclass_name', 'description', 'caster_type', 'spellcasting_ability',
                'spell_preparation', 'source', 'updated_at'],
        );

        // 3. Subclass features. Subclass slugs are only unique within a class, so the lookup
        //    key is "class-slug/subclass-slug".
        $subclassIds = DB::table('dnd_subclasses')
            ->join('dnd_classes', 'dnd_classes.class_id', '=', 'dnd_subclasses.class_id')
            ->where('dnd_classes.ruleset', $ruleset)
            ->get(['dnd_classes.slug as class_slug', 'dnd_subclasses.slug', 'dnd_subclasses.subclass_id'])
            ->mapWithKeys(fn ($row) => ["{$row->class_slug}/{$row->slug}" => $row->subclass_id]);

        $subclassFeatures = [];
        foreach ($classes as $c) {
            foreach ($c['subclasses'] as $s) {
                foreach ($s['features'] as $f) {
                    $subclassFeatures[] = [
                        'subclass_id' => $subclassIds["{$c['slug']}/{$s['slug']}"],
                        'feature_name' => $f['name'],
                        'subclass_level' => $f['level'],
                        'description' => $f['description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        DB::table('dnd_subclass_features')->upsert(
            $subclassFeatures,
            ['subclass_id', 'feature_name', 'subclass_level'],
            ['description', 'updated_at'],
        );
    }

    private function seedRaces(string $ruleset, string $source, array $races): void
    {
        $now = now();

        DB::table('dnd_races')->upsert(
            array_map(fn (array $r) => [
                'ruleset' => $ruleset,
                'slug' => $r['slug'],
                'race_name' => $r['name'],
                'description' => $r['description'],
                'source' => $source,
                'created_at' => $now,
                'updated_at' => $now,
            ], $races),
            ['ruleset', 'slug'],
            ['race_name', 'description', 'source', 'updated_at'],
        );

        $raceIds = DB::table('dnd_races')->where('ruleset', $ruleset)->pluck('race_id', 'slug');

        $features = [];
        foreach ($races as $r) {
            foreach ($r['features'] as $f) {
                $features[] = [
                    'race_id' => $raceIds[$r['slug']],
                    'feature_name' => $f['name'],
                    'description' => $f['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('dnd_race_features')->upsert(
            $features,
            ['race_id', 'feature_name'],
            ['description', 'updated_at'],
        );
    }

    private function seedBackgrounds(string $ruleset, string $source, array $backgrounds): void
    {
        $now = now();

        DB::table('dnd_backgrounds')->upsert(
            array_map(fn (array $b) => [
                'ruleset' => $ruleset,
                'slug' => $b['slug'],
                'background_name' => $b['name'],
                'background_description' => $b['description'],
                'source' => $source,
                'created_at' => $now,
                'updated_at' => $now,
            ], $backgrounds),
            ['ruleset', 'slug'],
            ['background_name', 'background_description', 'source', 'updated_at'],
        );
    }
}
