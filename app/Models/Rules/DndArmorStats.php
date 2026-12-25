<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// The numbers of one armor or shield. Belongs to exactly one DndItem and shares its id.
class DndArmorStats extends Model
{
    protected $table = 'dnd_armor_stats';
    protected $primaryKey = 'item_id';
    // The key is the item's id, not a number of its own, so Laravel must not expect a new one.
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['stealth_disadvantage' => 'boolean'];
    }
}
