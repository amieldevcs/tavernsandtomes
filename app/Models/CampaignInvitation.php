<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;


class CampaignInvitation extends Model
{
    use HasUlids;

    // How long the invite stays valid
    public const VALID_DAYS = 7;

    protected $primaryKey = 'invitation_id';

    protected $fillable = [
        'campaign_id',
        'email',
        'token',
        'invited_by',
        'expires_at'
    ];
    
    protected function casts(): array
    {
        return [
            'expires_at'    => 'datetime',
            'accepted_at'   => 'datetime',
            'declined_at'   => 'datetime',
            'revoked_at'    => 'datetime',
        ];
    }

    /**
     * Create new string token for the invitation
     * 
     * @return string
     */
    public static function newToken(): string
    {
        return Str::random(48);
    }

    /**
     * Campaign relations
     * 
     * @return BelongsTo<TRelatedModel, CampaignInvitation>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    /**
     * Points to the user that sent the invite
     * 
     * @return BelongsTo<TRelatedModel, CampaignInvitation>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * 
     * 
     * @param Builder $query
     * @return Builder
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    public function status(): string
    {
        return match(true) {
            $this->accepted_at !== null => 'accepted',
            $this->declined_at !== null => 'declined',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }

     public function isPending(): bool
    {
        return $this->status() === 'pending';
    }

}
