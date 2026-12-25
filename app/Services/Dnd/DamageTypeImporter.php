<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Rules\DndDamageType;

// GET /damage-types -> dnd_damage_types. Small list (13), one detail request each.
class DamageTypeImporter extends RulesImporter
{
    public function import(string $ruleset, ?callable $progress = null): int
    {
        $api = $this->api->forRuleset($ruleset);
        $imported = 0;

        // The list only has index/name: fetch every detail (in parallel batches).
        $details = $api->getMany(array_map(
            fn (array $ref) => 'damage-types/'.$ref['index'],
            $api->getAll('damage-types'),
        ));

        foreach ($details as $detail) {
            // updateOrCreate on (ruleset, slug): re-running updates rows instead of duplicating.
            DndDamageType::updateOrCreate(
                ['ruleset' => $ruleset, 'slug' => $detail['index']],
                [
                    'damage_type_name' => $detail['name'],
                    'description' => $this->text($detail, 'desc', 'description'),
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
