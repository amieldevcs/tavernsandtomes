<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// Fire, Cold, Necrotic... one row per ruleset. Imported by php artisan dnd:sync-rules.
class DndDamageType extends Model
{
    protected $table = 'dnd_damage_types';
    protected $primaryKey = 'damage_type_id';

    // Only the importer writes rules data, so nothing needs guarding.
    protected $guarded = [];
}
