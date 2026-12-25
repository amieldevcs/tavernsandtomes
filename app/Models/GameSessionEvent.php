<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SessionEventType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a session log ("Gor'thar attacks the goblin, 14 to hit, 7 damage").
 */
class GameSessionEvent extends Model
{
    use HasUlids;

    protected $primaryKey = 'game_session_event_id';

    // position is NOT fillable: the server decides it (append = last + 1, or the reorder
    // endpoint). Letting the client send it would allow two lines with the same spot.
    protected $fillable = [
        'log_type',
        'log_characters',
        'log_action',
        'note',
        'round',
        'details',
        'logged_at',
    ];

    protected function casts(): array
    {
        return [
            // jsonb column <-> PHP array, both directions.
            'details' => 'array',
            'logged_at' => 'datetime',
            // The cast key must be the COLUMN name. It used to say "type", which
            // silently did nothing because there is no "type" column.
            'log_type' => SessionEventType::class,
            'round' => 'integer',
            'position' => 'integer',
        ];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class, 'session_id', 'session_id');
    }
}
