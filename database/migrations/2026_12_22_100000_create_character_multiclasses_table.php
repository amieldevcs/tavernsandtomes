<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The EXTRA classes of a multiclassed character. The class they started with stays on
        // characters (class_id, subclass_id), because it keeps special rules (it decides the
        // saving throw proficiencies and the full hit die at level 1), and because most
        // characters never have a second one.
        //
        // characters.level is the TOTAL level. The levels here are part of it, and whatever is
        // left belongs to the starting class: level 5 with "Wizard 2" here = Paladin 3 / Wizard 2.
        // Storing the starting class's level as well could make the numbers disagree.
        Schema::create('character_multiclasses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('character_id')
                ->constrained('characters')
                ->cascadeOnDelete();

            // Same choices as on characters: a class in use can't be deleted from the rules
            // data; a removed subclass just leaves the character without one.
            $table->foreignId('class_id')
                ->constrained('dnd_classes', 'class_id')
                ->restrictOnDelete();
            $table->foreignId('subclass_id')
                ->nullable()
                ->constrained('dnd_subclasses', 'subclass_id')
                ->nullOnDelete();

            $table->unsignedTinyInteger('level')->default(1);

            $table->timestamps();

            // More levels in a class raise its level; they never add a second row.
            $table->unique(['character_id', 'class_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_multiclasses');
    }
};
