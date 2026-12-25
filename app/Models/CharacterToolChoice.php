<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One tool a player picked where the race or class lets them choose.
class CharacterToolChoice extends Model
{
    // character_id is NOT fillable: rows are only made through $character->toolChoices().
    protected $fillable = ['tool_grant_id', 'item_id'];
}
