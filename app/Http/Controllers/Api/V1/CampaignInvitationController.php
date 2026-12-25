<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCampaignInvitationRequest;
use App\Http\Resources\CampaignInvitationResource;
use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\User;
use App\Notifications\CampaignInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

final class CampaignInvitationController extends Controller
{
    // GET /campaigns/{campaign}/invitations
    public function index(Campaign $campaign): AnonymousResourceCollection
    {
        Gate::authorize('manageMembers', $campaign);

        // Cancelled (revoked) invitations are noise on this list, so leave them out.
        $invitations = $campaign->invitations()
            ->with('inviter')
            ->whereNull('revoked_at')
            ->latest()
            ->get();

        // "Has this person made a character in THIS campaign?" Two queries for the whole list
        // (accounts by email, then characters by user) instead of two per invitation.
        $userIds = User::query()
            ->whereIn(DB::raw('LOWER(email)'), $invitations->pluck('email')) // invitation emails are stored lowercase
            ->get(['id', 'email'])
            ->mapWithKeys(fn (User $user) => [mb_strtolower($user->email) => $user->id]); // [email => user id]

        $withCharacter = $campaign->characters()
            ->whereIn('user_id', $userIds->values())
            ->pluck('user_id')
            ->flip();                                 // [user id => index], for fast lookups

        $invitations->each(function (CampaignInvitation $invitation) use ($userIds, $withCharacter): void {
            $userId = $userIds[$invitation->email] ?? null;
            // Not a column: a computed flag the resource reads. Never saved.
            $invitation->setAttribute('has_character', $userId !== null && $withCharacter->has($userId));
        });

        // Status is computed in PHP (expires_at vs now), so sort here rather than in SQL.
        // Accepted players first, then those still pending, then declined/expired.
        // sortBy is stable, so each group keeps the newest-first order from latest().
        $order = ['accepted' => 0, 'pending' => 1, 'declined' => 2, 'expired' => 3];

        return CampaignInvitationResource::collection(
            $invitations->sortBy(fn (CampaignInvitation $i) => $order[$i->status()] ?? 9)->values()
        );
    }

    // POST /campaigns/{campaign}/invitations   body: {"emails": ["a@x.com", "b@y.com"]}
    public function store(StoreCampaignInvitationRequest $request, Campaign $campaign): JsonResponse
    {
        $inviter = $request->user();
        $sent = [];
        $skipped = [];

        foreach ($request->validated('emails') as $email) {

            // Already an active member? Nothing to invite.
            $alreadyMember = $campaign->members()
                ->whereRaw('LOWER(users.email) = ?', [$email])
                ->exists();

            if ($alreadyMember) {
                $skipped[] = ['email' => $email, 'reason' => 'already_member'];

                continue;
            }

            // One live invitation per email. Inviting again refreshes it and resends the email.
            $invitation = $campaign->invitations()->where('email', $email)->pending()->first();

            if ($invitation) {
                $invitation->forceFill([
                    'expires_at' => now()->addDays(CampaignInvitation::VALID_DAYS),
                    'invited_by' => $inviter->id,
                ])->save();
            } else {
                $invitation = $campaign->invitations()->create([
                    'email' => $email,
                    'token' => CampaignInvitation::newToken(),
                    'invited_by' => $inviter->id,
                    'expires_at' => now()->addDays(CampaignInvitation::VALID_DAYS),
                ]);
            }

            // Existing account: email + in-app notification. Unknown email: email only.
            $notification = new CampaignInvitationNotification($invitation);
            $existingUser = User::whereRaw('LOWER(email) = ?', [$email])->first();

            if ($existingUser) {
                $existingUser->notify($notification);
            } else {
                Notification::route('mail', $email)->notify($notification);
            }

            $sent[] = $invitation->load('inviter');
        }

        return CampaignInvitationResource::collection(collect($sent))
            ->additional(['skipped' => $skipped])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    // DELETE /campaigns/{campaign}/invitations/{invitation}  (cancel a pending invitation)
    public function destroy(Campaign $campaign, CampaignInvitation $invitation): Response
    {
        Gate::authorize('manageMembers', $campaign);

        if (! $invitation->isPending()) {
            abort(Response::HTTP_CONFLICT, 'Only pending invitations can be cancelled.');
        }

        $invitation->forceFill(['revoked_at' => now()])->save();

        return response()->noContent();
    }
}
