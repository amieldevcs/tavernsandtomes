<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Rules\DndWeaponProperty;

/**
 * GET /weapon-properties (and the 2024 /weapon-mastery-properties) -> dnd_weapon_properties.
 * Run before items: a weapon links to its properties.
 */
class WeaponPropertyImporter extends RulesImporter
{
    // The API marks the weapons a monk can use as "Monk", but the rules have no such property.
    private const NOT_A_PROPERTY = ['monk'];

    public function import(string $ruleset, ?callable $progress = null): int
    {
        $api = $this->api->forRuleset($ruleset);

        // Weapon mastery is new in 2024; the 2014 API has no such endpoint.
        $endpoints = ['weapon-properties' => 'property'];
        if ($ruleset === '2024') {
            $endpoints['weapon-mastery-properties'] = 'mastery';
        }

        $imported = 0;
        foreach ($endpoints as $endpoint => $type) {
            $slugs = array_diff(array_column($api->getAll($endpoint), 'index'), self::NOT_A_PROPERTY);

            foreach ($api->getMany(array_map(fn (string $slug) => $endpoint.'/'.$slug, array_values($slugs))) as $detail) {
                DndWeaponProperty::updateOrCreate(
                    ['ruleset' => $ruleset, 'slug' => $detail['index']],
                    [
                        'type' => $type,
                        'property_name' => $detail['name'],
                        'description' => $this->text($detail, 'desc', 'description'),
                        'source' => self::SOURCES[$ruleset],
                    ],
                );

                $imported++;
                if ($progress) {
                    $progress();
                }
            }
        }

        return $imported;
    }
}
