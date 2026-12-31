<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Dnd\ConditionImporter;
use App\Services\Dnd\DamageTypeImporter;
use App\Services\Dnd\GlobalCompendium;
use App\Services\Dnd\ItemImporter;
use App\Services\Dnd\RulesImporter;
use App\Services\Dnd\SpellImporter;
use App\Services\Dnd\WeaponPropertyImporter;
use Illuminate\Console\Command;

/**
 * Pulls rules reference data from dnd5eapi.co into the dnd_ tables.
 *
 *   php artisan dnd:sync-rules                                  everything, both rulesets
 *   php artisan dnd:sync-rules --ruleset=2024                   only 2024
 *   php artisan dnd:sync-rules --only=spells --only=conditions  only some data sets
 *
 * Safe to run again at any time: rows are matched on (ruleset, slug) and updated. Edits made in the
 * admin panel are kept.
 * Run it after migrate:fresh --seed (spells link to the seeded classes).
 */
class SyncRules extends Command
{
    protected $signature = 'dnd:sync-rules
        {--ruleset=* : 2014 and/or 2024 (default: both)}
        {--only=* : damage-types, conditions, spells, weapon-properties and/or items (default: all)}';

    protected $description = 'Import spells, conditions, damage types and items (2014 and 2024) from dnd5eapi.co';

    // In run order: spells and items link to damage types, and items to weapon properties.
    private const DATASETS = [
        'damage-types' => DamageTypeImporter::class,
        'conditions' => ConditionImporter::class,
        'spells' => SpellImporter::class,
        'weapon-properties' => WeaponPropertyImporter::class,
        'items' => ItemImporter::class,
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
                $kept = [];
                try {
                    $count = $importer->import($ruleset, fn () => $bar->advance());
                } finally {
                    // What dev users changed in the admin panel goes back on top. "finally": also when
                    // the API stops answering halfway, because some rows are overwritten by then.
                    if (isset(GlobalCompendium::TYPES[$name])) {
                        $kept = app(GlobalCompendium::class)->apply($name, $ruleset);
                    }
                }
                $bar->finish();
                $this->newLine();
                $this->line("  {$count} imported.");
                foreach ([...$importer->warnings, ...$kept] as $warning) {
                    $this->warn("  {$warning}");
                }
            }
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
