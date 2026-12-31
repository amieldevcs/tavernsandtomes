<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rules\RulesOverride;
use App\Services\Dnd\RulesImporter;
use Database\Seeders\RulesCsvSeeder;
use Database\Seeders\SrdSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Runs the rules commands from the browser. Only the ones below, never a command somebody types.
 *
 * The live site has no queue worker, so a command runs inside the request itself. All of it together
 * takes about 5 minutes, too long for one request. That's why the page sends one small step at a time.
 */
class CommandController extends Controller
{
    // In the order they must run: spells and items link to damage types, items to weapon properties.
    private const DATASETS = ['damage-types', 'conditions', 'spells', 'weapon-properties', 'items'];

    public function index(): Response
    {
        return Inertia::render('Commands', [
            'datasets' => self::DATASETS,
            'rulesets' => RulesImporter::RULESETS,
            'edits' => RulesOverride::count(),
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        $step = $request->validate([
            'command' => ['required', Rule::in(['sync', 'seed'])],
            'dataset' => ['required_if:command,sync', Rule::in(self::DATASETS)],
            'ruleset' => ['required_if:command,sync', Rule::in(RulesImporter::RULESETS)],
        ]);

        // One at a time for everybody: two syncs would write the same rows. The lock lets go by itself
        // after 10 minutes, in case the server stops halfway.
        $lock = Cache::lock('admin-rules-command', 600);
        if (! $lock->get()) {
            return response()->json(['message' => 'Another command is still running. Try again in a moment.'], 409);
        }

        // PHP normally stops a page after 30 seconds and 128 MB. Items take almost two minutes.
        set_time_limit(0);
        ini_set('memory_limit', '512M');
        // Closing the tab doesn't cut a step in half.
        ignore_user_abort(true);

        try {
            $ok = true;
            $output = '';
            foreach ($this->commands($step) as [$command, $options]) {
                $ok = $ok && Artisan::call($command, $options) === 0;
                $output .= Artisan::output();
            }
        } catch (Throwable $e) {
            report($e);
            [$ok, $output] = [false, $e->getMessage()];
        } finally {
            $lock->release();
        }

        return response()->json(['ok' => $ok, 'output' => $this->clean($output)]);
    }

    /**
     * @param  array<string, string>  $step
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private function commands(array $step): array
    {
        if ($step['command'] === 'sync') {
            return [['dnd:sync-rules', ['--ruleset' => [$step['ruleset']], '--only' => [$step['dataset']]]]];
        }

        // Always both: the CSV files correct what the first one writes. --force, because Laravel asks
        // "are you sure?" on the live site and nobody is there to answer.
        return [
            ['db:seed', ['--class' => SrdSeeder::class, '--force' => true]],
            ['db:seed', ['--class' => RulesCsvSeeder::class, '--force' => true]],
        ];
    }

    // Without colours, progress bars and empty lines.
    private function clean(string $output): string
    {
        $lines = preg_split('/\R/', (string) preg_replace('/\e\[[0-9;]*m/', '', $output));

        return implode("\n", array_filter($lines, fn (string $line) => trim($line) !== '' && ! preg_match('/[▓░]|\[[=>-]+\]/u', $line)));
    }
}
