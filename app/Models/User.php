<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // May open the admin panel. NOT fillable: only the dev-user command sets it.
            'is_dev_user' => 'boolean',
        ];
    }

    /**
     * Every campaign this user has joined (and not left).
     * wherePivotNull('left_at') filters on the campaign_members table.
     */
    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class, 'campaign_members', 'user_id', 'campaign_id')
            ->withPivot('role', 'is_admin', 'is_story_writer', 'joined_at')
            ->wherePivotNull('left_at')
            ->withTimeStamps();

    }

    // Their heroes, at most one per campaign.
    public function characters(): HasMany
    {
        return $this->hasMany(Character::class);
    }

    public function currentCampaign(): BelongsTo {

        // 3rd argument = the column on the OTHER table (campaigns.campaign_id, not "id").
        return $this->belongsTo(Campaign::class, 'current_campaign_id', 'campaign_id');
    }

    /**
     * Work out which campaign the user is in right now, and keep the column honest.
     * 
     * 1. use the stored choice if still valid (still a member; campaign not soft delete)
     * 2. Otherwise fall back to the campaign they joined most recently
     * 3. Self-heal: save the fallback to the next request agrees. save() does nothing when nothing changed
     * 
     * Returns null only when the user has no campaign at all
     */
    public function resolveCurrentCampaign(): ?Campaign {
        $campaign = null;

        // check if user have current campaign, then get first
        if( $this->current_campaign_id !== null ) {
            $campaign = $this->campaigns()->whereKey($this->current_campaign_id)->first();
        }

        // if there is no campaign selected
        if( $campaign === null ) {

            $campaign = $this->campaigns()->orderByDesc('campaign_members.id')->first();

            $this->forceFill(['current_campaign_id' => $campaign?->getKey()])->save();
        }

        return $campaign;
    }
}
