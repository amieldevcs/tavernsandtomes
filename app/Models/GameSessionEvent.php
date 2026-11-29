<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Enums\SessionEventType;

class GameSessionEvent extends Model
{
    use HasUlids;

    protected $primaryKey = 'game_session_event_id';

    protected $fillable = [
        'log_type',
        'log_characters',
        'log_action',
        'note',
        'round',
        'details',
        'logged_at'
    ];

    protected $guarded = [];

    protected function casts(): array {
        return [
            "details" => "array",
            "logged_at" => "datetime",
            "type" => SessionEventType::class,
            "round" => "integer"
        ];
    }

    /**
     * Game session summary
     * 
     * @return BelongsTo
     */
    public function gameSessions(): BelongsTo {
        return $this->belongsTo(GameSession::class, 'session_id', 'session_id');
    }
}
