<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\GameSession;
use App\Models\Rules\DndItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const WEEKS = 12;

    public function __invoke(): Response
    {
        return Inertia::render('Dashboard', [
            'totals' => [
                'users' => $this->total(User::query()),
                'campaigns' => $this->total(Campaign::query()),
                'characters' => $this->total(Character::query()),
                'sessions' => $this->total(GameSession::query()),
                'homebrew' => $this->total(DndItem::homebrew()),
            ],
            'signups' => $this->perWeek(User::query(), 'created_at'),
            // session_date, not created_at: when it was played, not when somebody typed it in.
            'sessions' => $this->perWeek(GameSession::query(), 'session_date'),
            'recentCampaigns' => Campaign::with('creator:id,name')->withCount('members')
                ->latest()->orderByDesc('campaign_id')->limit(5)->get()
                ->map(fn (Campaign $c) => [
                    'id' => $c->campaign_id, 'name' => $c->campaign_name, 'creator' => $c->creator?->name,
                    'members' => $c->members_count, 'created_at' => $c->created_at,
                ]),
            'recentUsers' => User::latest()->orderByDesc('id')->limit(5)->get()
                ->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'verified' => $u->email_verified_at !== null, 'created_at' => $u->created_at,
                ]),
            'rules' => $this->rules(),
        ]);
    }

    /** @return array{total: int, week: int} everything, and what was added in the last 7 days */
    private function total(Builder $query): array
    {
        return [
            'total' => $query->count(),
            'week' => (clone $query)->where($query->qualifyColumn('created_at'), '>=', now()->subDays(7))->count(),
        ];
    }

    /**
     * Counts per week, Monday to Sunday, ending with this week. The database only returns weeks that
     * have something, so the empty ones are filled in: a quiet week must show as 0, not be skipped.
     *
     * @return list<array{week: string, count: int}>
     */
    private function perWeek(Builder $query, string $column): array
    {
        $first = now()->startOfWeek()->subWeeks(self::WEEKS - 1);
        // A session can be planned ahead. Those weeks aren't on the chart.
        $counts = $query->whereBetween($column, [$first, now()->endOfWeek()])
            ->selectRaw("to_char(date_trunc('week', {$column}), 'YYYY-MM-DD') as week, count(*) as total")
            ->groupBy('week')->pluck('total', 'week');

        return array_map(function (int $i) use ($first, $counts): array {
            $week = $first->copy()->addWeeks($i)->toDateString();

            return ['week' => $week, 'count' => (int) ($counts[$week] ?? 0)];
        }, range(0, self::WEEKS - 1));
    }

    /**
     * How much rules data there is per edition. Shows at a glance whether dnd:sync-rules ran.
     *
     * @return list<array<string, int|string>>
     */
    private function rules(): array
    {
        $tables = ['races' => 'dnd_races', 'classes' => 'dnd_classes', 'spells' => 'dnd_spells', 'items' => 'dnd_items'];
        $counts = array_map(fn (string $table) => DB::table($table)
            // Homebrew is in the items table too, but it isn't rules data.
            ->when($table === 'dnd_items', fn ($q) => $q->whereNull('campaign_id'))
            ->groupBy('ruleset')->selectRaw('ruleset, count(*) as total')->pluck('total', 'ruleset'), $tables);

        return array_map(fn (string $ruleset) => [
            'ruleset' => $ruleset, ...array_map(fn ($c) => (int) ($c[$ruleset] ?? 0), $counts),
        ], ['2014', '2024']);
    }
}
