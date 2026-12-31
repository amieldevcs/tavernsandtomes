<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\SessionStatus;
use App\Http\Controllers\Controller;
use App\Models\GameSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameSessionController extends Controller
{
    use ListsRecords;

    public function index(Request $request): Response
    {
        $search = $this->text($request, 'search');
        $status = $this->choice($request, 'status', array_column(SessionStatus::cases(), 'value'));

        $query = GameSession::query()
            ->with(['campaign' => fn ($q) => $q->withTrashed()])
            ->withCount(['events', 'participants', 'npcs', 'locations'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('title', $this->like($search))
                ->orWhereHas('campaign', fn ($q) => $q->withTrashed()->whereLike('campaign_name', $this->like($search)))))
            ->when($status !== '', fn ($q) => $q->where('status', $status));

        return Inertia::render('Sessions/Index', $this->listing(
            $request, $query, ['session_date', 'session_number', 'title', 'events_count', 'participants_count'], 'desc',
            // "notes" is left out on purpose: those are personal notes of the campaign.
            fn (GameSession $s) => [
                'id' => $s->session_id,
                'number' => $s->session_number,
                'title' => $s->title,
                'date' => $s->session_date?->toDateString(),
                'status' => $s->status,
                'location' => $s->real_world_location,
                'summary' => $s->session_summary ?? $s->ai_summary,
                'events' => $s->events_count,
                'participants' => $s->participants_count,
                'npcs' => $s->npcs_count,
                'locations' => $s->locations_count,
                'campaign' => ['id' => $s->campaign_id, 'name' => $s->campaign?->campaign_name],
            ],
            ['status' => $status],
        ));
    }
}
