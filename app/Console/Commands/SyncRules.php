<?php

namespace App\Console\Commands;

use App\Services\Dnd\ConditionImporter;
use App\Services\Dnd\DamageTypeImporter;
use App\Services\Dnd\RulesImporter;
use App\Services\Dnd\SpellImporter;
use Illuminate\Console\Command;

/**
 * Pulls rules reference data from dnd5eapi.co into the dnd_ tables.
 *
 *   php artisan dnd:sync-rules                                  everything, both rulesets
 *   php artisan dnd:sync-rules --ruleset=2024                   only 2024
 *   php artisan dnd:sync-rules --only=spells --only=conditions  only some data sets
 *
 * Safe to run again at any time: rows are matched on (ruleset, slug) and updated.
 * Run it after migrate:fresh --seed (spells link to the seeded classes).
 */
class SyncRules extends Command
{
    protected $signature = 'dnd:sync-rules
        {--ruleset=* : 2014 and/or 2024 (default: both)}
        {--only=* : damage-types, conditions and/or spells (default: all)}';

    protected $description = 'Import spells, conditions and damage types (2014 and 2024) from dnd5eapi.co';

    // In run order: spells link to damage types, so damage types go first.
    private const DATASETS = [
        'damage-types' => DamageTypeImporter::class,
        'conditions' => ConditionImporter::class,
        'spells' => SpellImporter::class,
    ];

    public function handle(): int
    {
        $rulesets = $this->option('ruleset') ?: RulesImporter::RULESETS;
        $only = $this->option('only') ?: array_keys(self::DATASETS);

        // Check the options before calling the API, so a typo fails fast with a clear message.
        $badRulesets = array_diff($rulesets, RulesImporter::RULESETS);
        $badDatasets = array_diff($only, array_keys(self::DATASETS));
        if ($badRulesets || $badDatasets) {
            $this->error('Unknown '.($badRulesets ? 'ruleset: '.implode(', ', $badRulesets) : 'data set: '.implode(', ', $badDatasets))
                .'. Rulesets: '.implode(', ', RulesImporter::RULESETS)
                .'. Data sets: '.implode(', ', array_keys(self::DATASETS)).'.');

            return self::INVALID;
        }

        foreach ($rulesets as $ruleset) {
            foreach (self::DATASETS as $name => $importerClass) {
                if (! in_array($name, $only, true)) {
                    continue;
                }

                $this->info("{$ruleset} {$name}...");
                /** @var RulesImporter $importer */
                $importer = app($importerClass);

                // A progress bar without a known total: the count comes from the API's list.
                $bar = $this->output->createProgressBar();
                $count = $importer->import($ruleset, fn () => $bar->advance());
                $bar->finish();
                $this->newLine();
                $this->line("  {$count} imported.");
            }
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
