<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// "A Fighter is trained with all armor, simple and martial weapons." Belongs to one class,
// subclass or race. Filled from equipment_proficiencies.csv.
class DndEquipmentGrant extends Model
{
    protected $table = 'dnd_equipment_grants';
    protected $primaryKey = 'equipment_grant_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['armor' => 'array', 'weapons' => 'array'];
    }
}
