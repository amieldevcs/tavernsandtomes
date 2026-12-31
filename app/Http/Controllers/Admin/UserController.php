<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    use ListsRecords;

    public function index(Request $request): Response
    {
        $search = $this->text($request, 'search');
        $status = $this->choice($request, 'status', ['verified', 'unverified', 'dev']);

        $query = User::query()->withCount(['campaigns', 'characters'])
            // Grouped in one where(): otherwise the "or" would also switch off the status filter.
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', $this->like($search))->orWhereLike('email', $this->like($search))))
            ->when($status === 'verified', fn ($q) => $q->whereNotNull('email_verified_at'))
            ->when($status === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->when($status === 'dev', fn ($q) => $q->where('is_dev_user', true));

        return Inertia::render('Users/Index', $this->listing(
            $request, $query, ['created_at', 'name', 'email', 'campaigns_count', 'characters_count'], 'desc',
            fn (User $u) => [...$this->summary($u), 'campaigns' => $u->campaigns_count, 'characters' => $u->characters_count],
            ['status' => $status],
        ));
    }

    public function show(User $user): Response
    {
        return Inertia::render('Users/Show', [
            'user' => $this->summary($user),
            'campaigns' => $user->campaigns()->orderBy('campaign_name')->get()->map(fn (Campaign $c) => [
                'id' => $c->campaign_id,
                'name' => $c->campaign_name,
                'role' => $c->pivot->role,
                'is_admin' => (bool) $c->pivot->is_admin,
                'is_story_writer' => (bool) $c->pivot->is_story_writer,
                'joined_at' => $c->pivot->joined_at,
            ]),
            'characters' => $user->characters()
                ->with(['race', 'dndClass', 'campaign' => fn ($q) => $q->withTrashed()])
                ->orderBy('character_name')->get()
                ->map(fn (Character $c) => [
                    'id' => $c->id,
                    'name' => $c->character_name,
                    'level' => $c->level,
                    'race' => $c->race?->race_name,
                    'class' => $c->dndClass?->class_name,
                    'campaign' => ['id' => $c->campaign_id, 'name' => $c->campaign?->campaign_name],
                ]),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'verified' => $user->email_verified_at !== null,
            'is_dev_user' => $user->is_dev_user,
            'created_at' => $user->created_at,
        ];
    }
}
