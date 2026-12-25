<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An in-game place (Waterdeep, the Yawning Portal...). Like Npc, it belongs to the
 * campaign so it can be re-used across sessions.
 *
 * The table is called forgotten_realms_location (singular), which is not what Laravel
 * would guess from the class name, so we name it explicitly.
 */
class Location extends Model
{
    use HasUlids;

    protected $table = 'forgotten_realms_location';

    protected $primaryKey = 'location_id';

    protected $fillable = ['name', 'type', 'description'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    public function sessions(): BelongsToMany
    {
        return $this->belongsToMany(GameSession::class, 'session_locations', 'location_id', 'session_id')
            ->withPivot('notes')
            ->withTimestamps();
    }
}
