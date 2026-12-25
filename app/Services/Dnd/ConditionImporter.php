<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Rules\DndCondition;

// GET /conditions -> dnd_conditions.
class ConditionImporter extends RulesImporter
{
    public function import(string $ruleset, ?callable $progress = null): int
    {
        $api = $this->api->forRuleset($ruleset);
        $imported = 0;

        // The list only has index/name: fetch every detail (in parallel batches).
        $details = $api->getMany(array_map(
            fn (array $ref) => 'conditions/'.$ref['index'],
            $api->getAll('conditions'),
        ));

        foreach ($details as $detail) {
            DndCondition::updateOrCreate(
                ['ruleset' => $ruleset, 'slug' => $detail['index']],
                [
                    'condition_name' => $detail['name'],
                    // Required column: an empty description becomes '' rather than failing.
                    'description' => $this->text($detail, 'desc', 'description') ?? '',
                    'source' => self::SOURCES[$ruleset],
                ],
            );

            $imported++;
            if ($progress) {
                $progress();
            }
        }

        return $imported;
    }
}
