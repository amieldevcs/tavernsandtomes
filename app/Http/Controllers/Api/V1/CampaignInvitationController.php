<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCampaignInvitationRequest;
use App\Http\Resources\CampaignInvitationResource;
use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\User;
use App\Notifications\CampaignInvitationNotification;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

final class CampaignInvitationController extends Controller
{
    // GET /campaigns/{campaign}/invitations
    public function index(Campaign $campaign)
    {
        Gate::authorize('manageMembers', $campaign);

        return CampaignInvitationResource::collection(
            $campaign->invitations()->with('inviter')->latest()->get()
        );
    }

    // POST /campaigns/{campaign}/invitations   body: {"emails": ["a@x.com", "b@y.com"]}
    public function store(StoreCampaignInvitationRequest $request, Campaign $campaign)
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
    public function destroy(Campaign $campaign, CampaignInvitation $invitation)
    {
        Gate::authorize('manageMembers', $campaign);

        if (! $invitation->isPending()) {
            abort(Response::HTTP_CONFLICT, 'Only pending invitations can be cancelled.');
        }

        $invitation->forceFill(['revoked_at' => now()])->save();

        return response()->noContent();
    }
}
