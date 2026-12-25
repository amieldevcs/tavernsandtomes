<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// One option of one starting equipment choice of a class. Filled from starting_equipment.csv.
class DndStartingEquipment extends Model
{
    protected $table = 'dnd_starting_equipment';
    protected $primaryKey = 'starting_equipment_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['items' => 'array', 'if_proficient' => 'boolean'];
    }
}
