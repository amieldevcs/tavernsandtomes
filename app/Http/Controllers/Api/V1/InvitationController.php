<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignResource;
use App\Models\CampaignInvitation;
use App\Models\User;
use App\Notifications\CampaignInvitationAcceptedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class InvitationController extends Controller
{

    // GET /invitations/{token}   PUBLIC: no login needed to see who invited you.
    public function show(string $token): JsonResponse
    {
        $invitation = CampaignInvitation::with(['campaign', 'inviter'])
            ->where('token', $token)
            ->firstOrFail();

        // The relationship is null when the campaign was (soft) deleted.
        abort_if($invitation->campaign === null, Response::HTTP_NOT_FOUND);

        return response()->json(['data' => [
            'campaign_name' => $invitation->campaign->campaign_name,
            'invited_by' => $invitation->inviter?->name,
            'email' => $invitation->email,
            'status' => $invitation->status(),
            'expires_at' => $invitation->expires_at->toIso8601String(),
            // Lets the page show "Log in" or "Create account".
            'account_exists' => User::whereRaw('LOWER(email) = ?', [$invitation->email])->exists(),
        ]]);
    }

     // POST /invitations/{token}/accept
    public function accept(Request $request, string $token): CampaignResource
    {
        $user = $request->user();

        $invitation = DB::transaction(function () use ($token, $user): CampaignInvitation {
            // Lock the row so a double click can't accept the same invitation twice.
            $invitation = CampaignInvitation::query()
                ->where('token', $token)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureRecipient($user, $invitation);
            $this->ensurePending($invitation);

            $campaign = $invitation->campaign ?? abort(Response::HTTP_NOT_FOUND, 'This campaign no longer exists.');

            // A plain player. The creator becomes DM later when the campaign starts.
            $campaign->addMember($user);

            $invitation->forceFill(['accepted_at' => now()])->save();

            // First campaign for this user? Make it their current one.
            if ($user->current_campaign_id === null) {
                $user->forceFill(['current_campaign_id' => $campaign->getKey()])->save();
            }

            return $invitation;
        });

        $this->markNotificationsRead($user, $invitation);

        // Tell the inviter. After the transaction, so nobody hears about an acceptance that was
        // rolled back. "?->" because the inviter's account may have been deleted since.
        $invitation->inviter?->notify(
            new CampaignInvitationAcceptedNotification($invitation, $invitation->campaign, $user)
        );

        return new CampaignResource($invitation->campaign->loadCount('members'));
    }

    // POST /invitations/{token}/decline
    public function decline(Request $request, string $token): Response
    {
        $user = $request->user();

        $invitation = CampaignInvitation::query()->where('token', $token)->firstOrFail();

        $this->ensureRecipient($user, $invitation);
        $this->ensurePending($invitation);

        $invitation->forceFill(['declined_at' => now()])->save();

        $this->markNotificationsRead($user, $invitation);

        return response()->noContent();
    }

    // Only the person the invitation was sent to may answer it. A forwarded link is useless
    // to anyone else, which is what makes a plain random token safe enough here.
    private function ensureRecipient(User $user, CampaignInvitation $invitation): void
    {
        if (! $user->hasVerifiedEmail()) {
            abort(Response::HTTP_FORBIDDEN, 'Please verify your email address before answering an invitation.');
        }

        if (mb_strtolower($user->email) !== $invitation->email) {
            abort(Response::HTTP_FORBIDDEN, 'This invitation was sent to a different email address.');
        }
    }

    // 410 Gone = "this existed but is no longer available".
    private function ensurePending(CampaignInvitation $invitation): void
    {
        if ($invitation->isPending()) {
            return;
        }

        abort(Response::HTTP_GONE, match ($invitation->status()) {
            'accepted' => 'This invitation has already been used.',
            'declined' => 'This invitation was declined.',
            'revoked' => 'This invitation was cancelled by the campaign admin.',
            default => 'This invitation has expired.',
        });
    }

    // Once answered, the matching bell notification is no longer "unread".
    private function markNotificationsRead(User $user, CampaignInvitation $invitation): void
    {
        $user->unreadNotifications
            ->filter(fn ($notification) => ($notification->data['invitation_id'] ?? null) === $invitation->invitation_id)
            ->each->markAsRead();
    }
}
