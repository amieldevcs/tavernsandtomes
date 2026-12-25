<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Campaign;
use App\Models\CampaignInvitation;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Tells the person who sent an invitation that it was accepted.
 *
 * Not queued on purpose (the invitation email is): this only inserts one row in the
 * notifications table, so there is no slow mail server to wait for.
 */
class CampaignInvitationAcceptedNotification extends Notification
{
    public function __construct(
        public readonly CampaignInvitation $invitation,
        public readonly Campaign $campaign,
        public readonly User $acceptedBy,
    ) {}

    /**
     * In-app bell only: good news, but not worth an email per player.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Copied into the notification (instead of looked up later), so the text still reads
     * correctly after a rename.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'invitation_id' => $this->invitation->invitation_id,
            'campaign_id' => $this->campaign->campaign_id, // the bell opens this campaign
            'campaign_name' => $this->campaign->campaign_name,
            'accepted_by' => $this->acceptedBy->name,
        ];
    }
}
