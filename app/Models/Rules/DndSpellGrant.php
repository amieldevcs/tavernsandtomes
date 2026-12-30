<?php

declare(strict_types=1);

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A spell a class or subclass gives by itself (see the spellcasting migration).
class DndSpellGrant extends Model
{
    protected $table = 'dnd_spell_grants';

    protected $primaryKey = 'spell_grant_id';

    protected $guarded = [];

    public $timestamps = false; // rewritten as a whole at every import

    public function spell(): BelongsTo
    {
        return $this->belongsTo(DndSpell::class, 'spell_id', 'spell_id');
    }

    public function subclass(): BelongsTo
    {
        return $this->belongsTo(DndSubclass::class, 'subclass_id', 'subclass_id');
    }
}
