<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Rules\DndItem;
use App\Services\Inventory\Coins;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\Pivot;
use App\Enums\CampaignRole;
use Illuminate\Support\Facades\DB;
use App\Models\CampaignInvitation;

class Campaign extends Model
{
    use HasUlids, SoftDeletes;

    protected $primaryKey = 'campaign_id';

    protected $fillable = [
        'campaign_name',
        'ruleset',
        'description',
        'created_by',
        'campaign_start_date',
        'campaign_end_date',
    ];

    // Tiny per-request cache.
    private array $membershipCache = [];

    protected function casts(): array
    {
        return [
            'campaign_start_date' => 'date',
            'campaign_end_date' => 'date',
        ];
    }

    /**
     * Dungeon Master Relationship
     */
    public function dungeonMaster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_dungeon_master');
    }

    /**
     * Return who created the campaign
     * 
     * @return BelongsTo<TRelatedModel, Campaign>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Members Relationship
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'campaign_members', 'campaign_id', 'user_id')
            ->withPivot('role', 'is_admin', 'is_story_writer', 'joined_at')
            ->wherePivotNull('left_at')
            ->withTimestamps();
    }

    // Returns the user's pivot row (their role and flags), or null if they
    // aren't a member. array_key_exists is used instead of isset() because
    // null ("not a member") is a legitimate answer we also want to cache.
    public function membershipFor(User $user): ?Pivot
    {
        $userId = (int) $user->getKey();

        // array_key_exists (not isset) because null is a valid cached answer:
        // "we checked, this user is not a member".
        if (! array_key_exists($userId, $this->membershipCache)) {
            $member = $this->members()->where('users.id', $userId)->first();

            // Members loaded through a pivot relation carry a ->pivot property.
            $this->membershipCache[$userId] = $member?->pivot;
        }

        return $this->membershipCache[$userId];
    }

    // Call this after changing someone's role within the same request,
    // otherwise the cache would keep returning the old answer.
    public function forgetMembershipCache(): void
    {
        $this->membershipCache = [];
    }

    /**
     * get the campaign members
     * 
     * @param User $user
     * @return bool
     */
    public function isMember(User $user): bool
    {
        return $this->membershipFor($user) !== null;
    }

    /**
     * Admin of the campaign
     * 
     * @param User $user
     * @return bool
     */
    public function isAdmin(User $user): bool
    {
        return (bool) $this->membershipFor($user)?->is_admin;
    }

    /**
     * Campaign started once the start button filled the started date
     * 
     * @return bool
     */
    public function isStarted(): bool 
    {
        return $this->campaign_start_date !== null;
    }

    /**
     * Get the Story writer of the campaign (might be used for session logs)
     * 
     * @param User $user
     * @return bool
     */
    public function isStoryWriter(User $user): bool
    {
        return (bool) $this->membershipFor($user)?->is_story_writer;
    }

    /**
     * Session Relationships
     */
    public function gameSessions(): HasMany
    {
        return $this->hasMany(GameSession::class, 'campaign_id', 'campaign_id')
            ->orderBy('session_number', 'desc');
    }

    /**
     * Check if the user is the DM of the Campaign
     */
    public function isDM(User $user): bool
    {
        return (int) $this->assigned_dungeon_master === (int) $user->id;
    }

    /**
     * Get the invitations
     * 
     * @return HasMany
     */
    // Heroes played in this campaign (one player may have one per campaign).
    public function characters(): HasMany
    {
        return $this->hasMany(Character::class, 'campaign_id', 'campaign_id');
    }

    // The party inventory: what nobody in particular carries.
    public function items(): HasMany
    {
        return $this->hasMany(OwnedItem::class, 'campaign_id', 'campaign_id')->orderBy('id');
    }

    // Money of the party AND of its characters; character_id says whose.
    public function ledger(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'campaign_id', 'campaign_id');
    }

    // The party's money in copper. Never stored: it's the sum of the ledger, so it can't disagree.
    public function moneyCp(): int
    {
        return (int) $this->ledger()->whereNull('character_id')->sum('amount_cp');
    }

    // The same money as coins.
    /** @return array<string, int> */
    public function coins(): array
    {
        return self::coinsOf($this->ledger()->whereNull('character_id')->get());
    }

    /**
     * @param  Collection<int, LedgerEntry>  $entries
     * @return array<string, int>
     */
    public static function coinsOf(Collection $entries): array
    {
        return Coins::settle($entries->reduce(fn (array $sum, LedgerEntry $e) => Coins::add($sum, $e->coins()), []));
    }

    // Items this campaign made itself, and its own versions of rules items.
    public function homebrew(): HasMany
    {
        // DndItem hides campaign-made items unless somebody asks for them.
        return $this->hasMany(DndItem::class, 'campaign_id', 'campaign_id')->withoutGlobalScope(DndItem::SHARED);
    }

    public function npcs(): HasMany
    {
        return $this->hasMany(Npc::class, 'campaign_id', 'campaign_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class, 'campaign_id', 'campaign_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(CampaignInvitation::class, 'campaign_id', 'campaign_id');
    }

    /**
     * Put a user into this campaign. Safe to call twice.
     * Someone who left earlier still has a campaign_members row (left_at), so we can re-activate that row instead of inserting a duplicate
     * 
     * @return void
     */
    public function addMember(User $user, CampaignRole $role = CampaignRole::Player, bool $isAdmin = false): void 
    {
        $row = DB::table('campaign_members')
            ->where('campaign_id', $this->getKey())
            ->where('user_id', $user->id)
            ->first();

        if( $row === null ) {
            $this->members()->attach( $user->id, [
                'role'=> $role->value,
                'is_admin' => $isAdmin,
                'joined_at' => now()
            ]);
        } elseif( $row->left_at !== null ){
            DB::table('campaign_members')
                ->where('id', $row->id)
                ->update([
                    'left_at' => null,
                    'joined_at' => now(),
                    'role' => $role->value,
                    'is_admin' => $isAdmin,
                    'updated_at' => now()
                ]);
        }

        $this->forgetMembershipCache();
    }
}
