<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A non-player character the party has met. Belongs to a CAMPAIGN (not a session), so
 * "Elminster" is one row even if he shows up in ten sessions.
 */
class Npc extends Model
{
    use HasUlids;

    protected $table = 'npcs';

    protected $primaryKey = 'npc_id';

    // campaign_id is set by the server, never from the request.
    protected $fillable = ['name', 'description'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    public function sessions(): BelongsToMany
    {
        return $this->belongsToMany(GameSession::class, 'session_npcs', 'npc_id', 'session_id')
            ->withPivot('notes')
            ->withTimestamps();
    }
}
