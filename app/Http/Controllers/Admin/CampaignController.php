<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\Character;
use App\Models\GameSession;
use App\Models\Rules\DndItem;
use App\Models\User;
use App\Services\Inventory\Coins;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CampaignController extends Controller
{
    use ListsRecords;

    public function index(Request $request): Response
    {
        $search = $this->text($request, 'search');
        $status = $this->choice($request, 'status', ['not_started', 'running', 'ended', 'deleted']);

        // withTrashed: campaigns are soft deleted, and an admin should still be able to find them.
        $query = Campaign::withTrashed()->with(['creator:id,name', 'dungeonMaster:id,name'])
            ->withCount(['members', 'characters', 'gameSessions', 'homebrew'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('campaign_name', $this->like($search))->orWhereLike('guild_name', $this->like($search))))
            // The same order as status() below, so a campaign is in exactly one of the four.
            ->when($status === 'deleted', fn ($q) => $q->whereNotNull('deleted_at'))
            ->when($status !== '' && $status !== 'deleted', fn ($q) => $q->whereNull('deleted_at'))
            ->when($status === 'ended', fn ($q) => $q->where('campaign_end_date', '<=', now()))
            ->when($status === 'not_started', fn ($q) => $q->whereNull('campaign_start_date'))
            ->when($status === 'running', fn ($q) => $q->whereNotNull('campaign_start_date'))
            ->when(in_array($status, ['not_started', 'running'], true), fn ($q) => $q->where(fn ($q) => $q
                ->whereNull('campaign_end_date')->orWhere('campaign_end_date', '>', now())));

        return Inertia::render('Campaigns/Index', $this->listing(
            $request, $query, ['created_at', 'campaign_name', 'members_count', 'characters_count', 'game_sessions_count', 'homebrew_count'], 'desc',
            fn (Campaign $c) => [
                ...$this->summary($c),
                'members' => $c->members_count,
                'characters' => $c->characters_count,
                'sessions' => $c->game_sessions_count,
                'homebrew' => $c->homebrew_count,
            ],
            ['status' => $status],
        ));
    }

    public function show(Campaign $campaign): Response
    {
        $campaign->load(['creator:id,name', 'dungeonMaster:id,name']);

        return Inertia::render('Campaigns/Show', [
            'campaign' => [
                ...$this->summary($campaign),
                'description' => $campaign->description,
                'emblem_url' => $campaign->guild_emblem_path ? Storage::disk('public')->url($campaign->guild_emblem_path) : null,
                'started_at' => $campaign->campaign_start_date?->toDateString(),
                'ended_at' => $campaign->campaign_end_date?->toDateString(),
                // Only the coins there are any of, biggest first.
                'coins' => array_filter(Coins::all($campaign->coins())),
            ],
            'members' => $campaign->members()->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->pivot->role,
                'is_admin' => (bool) $u->pivot->is_admin,
                'is_story_writer' => (bool) $u->pivot->is_story_writer,
                'joined_at' => $u->pivot->joined_at,
            ]),
            'characters' => $campaign->characters()->with(['race', 'dndClass', 'user:id,name'])->orderBy('character_name')->get()
                ->map(fn (Character $c) => [
                    'id' => $c->id,
                    'name' => $c->character_name,
                    'level' => $c->level,
                    'race' => $c->race?->race_name,
                    'class' => $c->dndClass?->class_name,
                    'player' => ['id' => $c->user_id, 'name' => $c->user?->name],
                ]),
            'sessions' => $campaign->gameSessions()->withCount(['events', 'participants'])->get()->map(fn (GameSession $s) => [
                'id' => $s->session_id,
                'number' => $s->session_number,
                'title' => $s->title,
                'date' => $s->session_date?->toDateString(),
                'status' => $s->status,
                'events' => $s->events_count,
                'participants' => $s->participants_count,
            ]),
            'homebrew' => $campaign->homebrew()->orderBy('item_name')->get()->map(fn (DndItem $i) => [
                'id' => $i->item_id,
                'name' => $i->item_name,
                'category' => $i->category,
                'rarity' => $i->rarity,
                'is_edit' => $i->replaces_item_id !== null,
            ]),
            // Never the token: whoever has it can accept the invitation.
            'invitations' => $campaign->invitations()->latest()->get()->map(fn (CampaignInvitation $i) => [
                'id' => $i->invitation_id,
                'email' => $i->email,
                'status' => $i->status(),
                'created_at' => $i->created_at,
            ]),
            'npcs' => $campaign->npcs()->orderBy('name')->pluck('name'),
            'locations' => $campaign->locations()->orderBy('name')->pluck('name'),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(Campaign $campaign): array
    {
        return [
            'id' => $campaign->campaign_id,
            'name' => $campaign->campaign_name,
            'guild' => $campaign->guild_name,
            'ruleset' => $campaign->ruleset,
            'status' => $this->status($campaign),
            'creator' => $campaign->creator?->only('id', 'name'),
            'dungeon_master' => $campaign->dungeonMaster?->only('id', 'name'),
            'created_at' => $campaign->created_at,
        ];
    }

    private function status(Campaign $campaign): string
    {
        return match (true) {
            $campaign->trashed() => 'deleted',
            $campaign->campaign_end_date?->isPast() ?? false => 'ended',
            ! $campaign->isStarted() => 'not_started',
            default => 'running',
        };
    }
}
