<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NoteColor;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One entry in a character's diary.
class CharacterNote extends Model
{
    use HasUlids;

    protected $primaryKey = 'character_note_id';

    // character_id is NOT fillable: it comes from the URL ($character->notes()->create()).
    protected $fillable = ['title', 'body', 'color', 'entry_date'];

    protected function casts(): array
    {
        return [
            'color' => NoteColor::class,
            'entry_date' => 'date',
        ];
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
