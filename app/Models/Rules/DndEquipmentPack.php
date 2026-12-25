<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// Explorer's Pack, Priest's Pack...: a named list of items. Filled from equipment_packs.csv.
class DndEquipmentPack extends Model
{
    protected $table = 'dnd_equipment_packs';
    protected $primaryKey = 'equipment_pack_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }
}
