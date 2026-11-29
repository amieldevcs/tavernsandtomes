<?php

namespace App\Models;

use App\Enums\SessionEventType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameSession extends Model
{
    use HasUlids;

    protected $primaryKey = 'session_id';

    protected $fillable = [
        'title',    
        'session_number',
        'session_date',
        'real_world_location',
        'notes',
        'session_summary',
    ];

    // Add casts to make sure data follows the correct data type
    protected function casts(): array
    {
        return [
            'session_number' => 'integer',
            'session_date' => 'date',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }

    public function event_log(): HasMany {
        return $this->hasMany(GameSessionEvent::class, 'session_id', 'session_id');
    }

    
}
