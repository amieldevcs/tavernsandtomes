<?php

declare(strict_types=1);

namespace App\Services\Dnd;

/**
 * Shared base for importers that pull one ruleset (2014 or 2024) from dnd5eapi.co.
 *
 * The two rulesets come back in slightly different shapes for the same thing:
 *  - 2014: "desc": ["paragraph 1", "paragraph 2"]   (a list)
 *  - 2024: "description": "paragraph 1\nparagraph 2" (one string)
 * text() hides that difference, so each importer reads fields the same way for both.
 */
abstract class RulesImporter
{
    public const RULESETS = ['2014', '2024'];

    // Same source labels as the SRD seeder, so all rules rows say where they came from.
    protected const SOURCES = ['2014' => 'SRD 5.1', '2024' => 'SRD 5.2'];

    /** @var list<string> Things worth a look after the last import; the command prints them. */
    public array $warnings = [];

    public function __construct(protected DndApiClient $api)
    {
    }

    /**
     * Imports every row of one ruleset and returns how many were saved.
     * $progress (optional) is called once per row, so the command can show a progress bar.
     */
    abstract public function import(string $ruleset, ?callable $progress = null): int;

    // Text that is a list in 2014 and a string in 2024 (or missing). Lines are joined with
    // a newline so list items ("- ...") stay one per line.
    protected function text(array $detail, string $listKey, ?string $stringKey = null): ?string
    {
        $value = $detail[$stringKey ?? $listKey] ?? $detail[$listKey] ?? null;
        if (is_array($value)) {
            $value = implode("\n", $value);
        }
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
