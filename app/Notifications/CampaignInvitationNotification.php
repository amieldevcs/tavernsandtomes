<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CampaignInvitation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class CampaignInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CampaignInvitation $invitation) {}

    /**
     * Existing users get email and an in-app notification
     * A brand new email address has no account to notify yet, so it gets the email
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ['mail', 'database'] : ['mail'];
    }

    // The page in the Vue app where the person accepts or declines.
    private function url(): string
    {
        return rtrim( config('app.frontend_url'), '/').'/invitations/'.$this->invitation->token;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $campaign = $this->invitation->campaign;
        $inviter = $this->invitation->inviter?->name ?? 'Guild Master';

        return (new MailMessage)
            ->subject("You're invited to join {$campaign->campaign_name}")
            ->greeting('Greetings, adventurer!')
            ->line("{$inviter} has invited you to join the campaign: {$campaign->campaign_name}")
            ->action('View invitation', $this->url())
            ->line('This invitation expires on '.$this->invitation->expires_at->toFormattedDateString().'.')
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }

    /**
     * Stored in the notifications table for the in-app bell. Only the recipient can read it.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
       return [
            'invitation_id' => $this->invitation->invitation_id,
            'token' => $this->invitation->token,
            'campaign_name' => $this->invitation->campaign->campaign_name,
            'invited_by' => $this->invitation->inviter?->name,
            'expires_at' => $this->invitation->expires_at->toIso8601String(),
        ];
    }
}
