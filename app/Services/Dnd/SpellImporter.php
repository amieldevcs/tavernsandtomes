<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndDamageType;
use App\Models\Rules\DndSpell;
use Illuminate\Support\Facades\DB;

/**
 * GET /spells -> dnd_spells, plus each spell's class list -> dnd_class_spells.
 *
 * Run AFTER damage types (a spell links to its damage type) and after the SRD seeder (the
 * class links need dnd_classes). Missing links are skipped, not errors: the spell itself is
 * still useful without them.
 */
class SpellImporter extends RulesImporter
{
    public function import(string $ruleset, ?callable $progress = null): int
    {
        $api = $this->api->forRuleset($ruleset);

        // Looked up once up front (slug => id) instead of one query per spell.
        $classIds = DndClass::where('ruleset', $ruleset)->pluck('class_id', 'slug');
        $damageTypeIds = DndDamageType::where('ruleset', $ruleset)->pluck('damage_type_id', 'slug');

        $imported = 0;

        // The list only has index/name; everything else needs a detail request per spell.
        // getMany() runs them in parallel batches; the progress bar moves as each is saved.
        $details = $api->getMany(array_map(
            fn (array $ref) => 'spells/'.$ref['index'],
            $api->getAll('spells'),
        ));

        foreach ($details as $detail) {
            // One transaction per spell: the spell and its class links are saved together.
            DB::transaction(function () use ($detail, $ruleset, $classIds, $damageTypeIds) {
                $spell = DndSpell::updateOrCreate(
                    ['ruleset' => $ruleset, 'slug' => $detail['index']],
                    [
                        'spell_name' => $detail['name'],
                        'level' => $detail['level'],
                        'school' => $detail['school']['name'],
                        'casting_time' => $detail['casting_time'],
                        'range' => $detail['range'],
                        'components' => implode(', ', $detail['components'] ?? []),
                        'material' => $this->text($detail, 'material'),
                        'duration' => $detail['duration'],
                        'concentration' => (bool) ($detail['concentration'] ?? false),
                        'ritual' => (bool) ($detail['ritual'] ?? false),
                        'description' => $this->text($detail, 'desc', 'description') ?? '',
                        'higher_level' => $this->text($detail, 'higher_level'),
                        'damage_type_id' => $damageTypeIds[$this->damageTypeSlug($detail)] ?? null,
                        'attack_type' => $detail['attack_type'] ?? null,
                        'source' => self::SOURCES[$ruleset],
                    ],
                );

                // sync(): the pivot ends up with exactly these classes (adds new links and
                // removes ones the API no longer lists).
                $ids = collect($detail['classes'] ?? [])
                    ->map(fn (array $c) => $classIds[$c['index']] ?? null)
                    ->filter()
                    ->values()
                    ->all();
                $spell->classes()->sync($ids);
            });

            $imported++;
            if ($progress) {
                $progress();
            }
        }

        return $imported;
    }

    // 2014: "damage" is a list of {damage_type, ...}; 2024: a single {damage_type, ...} object.
    private function damageTypeSlug(array $detail): ?string
    {
        $damage = $detail['damage'] ?? null;
        if (! is_array($damage)) {
            return null;
        }
        if (array_is_list($damage)) {
            $damage = $damage[0] ?? [];
        }

        return $damage['damage_type']['index'] ?? null;
    }
}
