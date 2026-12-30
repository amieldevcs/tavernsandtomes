<?php

declare(strict_types=1);

namespace App\Services\Dnd;

use RuntimeException;
use SplFileObject;

// Reads the rules CSVs that are applied after an import (items.csv, spells.csv...).
class RulesCsv
{
    /**
     * Every row by its line number, with empty cells left out (= "keep what's there") and the word
     * NULL as a real null (= "clear it"). A file that doesn't exist has no rows.
     *
     * @return array<int, array<string, ?string>>
     */
    public static function rows(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $csv = new SplFileObject($path);
        $csv->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $header = null;
        $rows = [];
        foreach ($csv as $index => $cells) {
            if ($header === null) {
                // Excel puts an invisible mark (BOM) before the first header.
                $cells[0] = preg_replace('/^\x{FEFF}/u', '', $cells[0]);
                $header = array_map(fn ($name) => strtolower(trim($name)), $cells);

                continue;
            }

            $line = $index + 1;
            if (count($cells) !== count($header)) {
                throw new RuntimeException(basename($path)." line {$line}: expected ".count($header).' columns, found '.count($cells).' (check for an unquoted comma).');
            }

            $rows[$line] = [];
            foreach (array_combine($header, $cells) as $column => $value) {
                $value = trim($value);
                if ($value !== '') {
                    $rows[$line][$column] = strtoupper($value) === 'NULL' ? null : $value;
                }
            }
        }

        return $rows;
    }
}
