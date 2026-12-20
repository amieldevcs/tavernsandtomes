<?php

namespace App\Models\Rules;

use Database\Factories\Rules\DndSubclassFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A subclass (Champion, Eldritch Knight...). Always belongs to one class; its ruleset is the class's.
#[UseFactory(DndSubclassFactory::class)]
class DndSubclass extends Model
{
    use HasFactory;

    protected $table = 'dnd_subclasses';
    protected $primaryKey = 'subclass_id';
    protected $guarded = [];

    public function dndClass(): BelongsTo
    {
        return $this->belongsTo(DndClass::class, 'class_id', 'class_id');
    }
}
