<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;

// One trait of a race (Darkvision, Trance...). Global rules data, written by the seeders only.
class DndRaceFeature extends Model
{
    protected $table = 'dnd_race_features';
    protected $primaryKey = 'race_feature_id';

    protected $guarded = [];
}
