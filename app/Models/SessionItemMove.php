<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Items that changed hands because of a log line. See App\Services\Inventory\LogEffects.
class SessionItemMove extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['bonus' => 'integer', 'value_cp' => 'integer', 'quantity' => 'integer', 'tags' => 'array'];
    }
}
