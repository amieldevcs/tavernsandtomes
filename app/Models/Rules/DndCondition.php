<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// Blinded, Prone, Grappled... one row per ruleset. Imported by php artisan dnd:sync-rules.
class DndCondition extends Model
{
    protected $table = 'dnd_conditions';
    protected $primaryKey = 'condition_id';

    // Only the importer writes rules data, so nothing needs guarding.
    protected $guarded = [];
}
