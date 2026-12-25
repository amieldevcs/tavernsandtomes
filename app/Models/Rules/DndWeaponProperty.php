<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// Versatile, Finesse... or a 2024 mastery (type = "mastery"). Imported by dnd:sync-rules.
class DndWeaponProperty extends Model
{
    protected $table = 'dnd_weapon_properties';
    protected $primaryKey = 'weapon_property_id';
    protected $guarded = [];
}
