<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Placeholder until character sheets are built. For now we only need to know
// WHO owns a character and WHICH campaign it plays in.
class Character extends Model
{
    protected $fillable = [
        'character_name',
        'user_id',
        'campaign_id',
        'race',
        'alignment',
        'character_biography',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }
}
