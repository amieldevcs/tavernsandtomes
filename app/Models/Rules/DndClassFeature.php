<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One feature a class gains at a level (Rage at Barbarian 1, Extra Attack at Fighter 5...).
// Global rules data, written by the seeders only.
class DndClassFeature extends Model
{
    protected $table = 'dnd_class_features';
    protected $primaryKey = 'class_feature_id';

    protected $guarded = [];

    public function dndClass(): BelongsTo
    {
        return $this->belongsTo(DndClass::class, 'class_id', 'class_id');
    }
}
