<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// The numbers of one weapon (damage, range). Belongs to exactly one DndItem and shares its id.
class DndWeaponStats extends Model
{
    protected $table = 'dnd_weapon_stats';
    protected $primaryKey = 'item_id';
    // The key is the item's id, not a number of its own, so Laravel must not expect a new one.
    public $incrementing = false;
    public $timestamps = false;
    protected $guarded = [];

    public function damageType(): BelongsTo
    {
        return $this->belongsTo(DndDamageType::class, 'damage_type_id', 'damage_type_id');
    }
}
