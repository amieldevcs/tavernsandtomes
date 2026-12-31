<?php

declare(strict_types=1);

namespace App\Models\Rules;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One change a dev user made to the global compendium. Written by App\Services\Dnd\GlobalCompendium only.
class RulesOverride extends Model
{
    protected $guarded = [];

    protected $attributes = ['changes' => '{}', 'original' => '{}', 'is_deleted' => false];

    protected function casts(): array
    {
        return ['is_deleted' => 'boolean', 'changes' => 'array', 'original' => 'array'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
