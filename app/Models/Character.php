<?php

namespace App\Models;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\Rules\DndSubclass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A player's hero in one campaign. Created through the step form in the web app
// (character, skills; starting items and abilities come later).
class Character extends Model
{
    // user_id, campaign_id and the two image paths are NOT fillable: the controller sets them from the logged-in
    // user and the URL, so a request body can never create a character for someone else.
    protected $fillable = [
        'character_name',
        'race_id',
        'alignment',
        'character_biography',
        'class_id',
        'subclass_id',
        'strength',
        'dexterity',
        'constitution',
        'intelligence',
        'wisdom',
        'charisma',
        'proficiency_bonus',
        'saving_throw_proficiencies',
        'skill_proficiencies',
        'skill_expertise',
        'saving_throw_expertise',
    ];

    // Defaults for the JSON lists, so a character made without them (e.g. in a test or
    // seeder) stores [] instead of failing the NOT NULL column.
    protected $attributes = [
        'saving_throw_proficiencies' => '[]',
        'skill_proficiencies' => '[]',
        'skill_expertise' => '[]',
        'saving_throw_expertise' => '[]',
    ];

    protected function casts(): array
    {
        return [
            // JSON column <-> PHP array, both ways.
            'saving_throw_proficiencies' => 'array',
            'skill_proficiencies' => 'array',
            'skill_expertise' => 'array',
            'saving_throw_expertise' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Race, class and subclass come from the global rules tables (see the dnd_ migration).
    public function race(): BelongsTo
    {
        return $this->belongsTo(DndRace::class, 'race_id', 'race_id');
    }

    // Not called class(): "class" is a reserved word in PHP.
    public function dndClass(): BelongsTo
    {
        return $this->belongsTo(DndClass::class, 'class_id', 'class_id');
    }

    public function subclass(): BelongsTo
    {
        return $this->belongsTo(DndSubclass::class, 'subclass_id', 'subclass_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id', 'campaign_id');
    }
}
