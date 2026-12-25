<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// One feature a subclass gives at a class level (Champion: Improved Critical at 3).
// Global rules data, written by the seeders only.
class DndSubclassFeature extends Model
{
    protected $table = 'dnd_subclass_features';
    protected $primaryKey = 'subclass_feature_id';

    protected $guarded = [];
}
