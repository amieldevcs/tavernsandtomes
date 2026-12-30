<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Spells on a character: what a spell does in numbers, which spells a class or subclass gives
 * for free, and which ones a character picked.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A new migration instead of an edit: dnd_spells is already on the live database.
        Schema::table('dnd_spells', function (Blueprint $table) {
            // [{"type": "fire", "dice": {"3": "8d6", "4": "9d6"}}]. The keys are slot levels, or
            // character levels for a cantrip. JSON, because a spell can do several types at once
            // and nothing ever searches by the dice. Healing is a "type" too.
            $table->json('damage')->nullable();
            // "dex" + "half" = a Dexterity save for half the damage.
            $table->string('save_ability', 3)->nullable();
            $table->string('save_success', 10)->nullable();
        });

        // Spells that come with a class or subclass (domain, oath, circle, patron spells).
        Schema::create('dnd_spell_grants', function (Blueprint $table) {
            $table->id('spell_grant_id');
            // One of the two is filled: 2024 classes grant spells as well (Ranger: Hunter's Mark).
            $table->foreignId('class_id')->nullable()->constrained('dnd_classes', 'class_id')->cascadeOnDelete();
            $table->foreignId('subclass_id')->nullable()->constrained('dnd_subclasses', 'subclass_id')->cascadeOnDelete();
            $table->foreignId('spell_id')->constrained('dnd_spells', 'spell_id')->cascadeOnDelete();
            // The level in that class at which it comes.
            $table->unsignedTinyInteger('class_level');
            // prepared: always ready and doesn't count against any limit.
            // expanded: only added to the list to choose from (2014 Warlock patrons).
            $table->enum('kind', ['prepared', 'expanded']);
            // Set when the player chooses one of several lists (Circle of the Land: "arctic").
            $table->string('variant', 30)->nullable();

            $table->index('class_id');
            $table->index('subclass_id');
        });

        // What the player picked: spells known, a wizard's spellbook, or prepared spells.
        Schema::create('character_spells', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            // The class it belongs to: a Cleric / Wizard keeps two separate lists, and the same
            // spell can be on both, each with its own spell save DC.
            $table->foreignId('class_id')->constrained('dnd_classes', 'class_id')->cascadeOnDelete();
            $table->foreignId('spell_id')->constrained('dnd_spells', 'spell_id')->cascadeOnDelete();
            // Only false for a spell that is in a spellbook but not prepared today.
            $table->boolean('is_prepared')->default(true);
            $table->timestamps();

            $table->unique(['character_id', 'class_id', 'spell_id']);
        });

        Schema::table('characters', function (Blueprint $table) {
            // The chosen variant per subclass slug: {"land": "arctic"}.
            $table->json('spell_variants')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('characters', fn (Blueprint $table) => $table->dropColumn('spell_variants'));
        Schema::dropIfExists('character_spells');
        Schema::dropIfExists('dnd_spell_grants');
        Schema::table('dnd_spells', fn (Blueprint $table) => $table->dropColumn(['damage', 'save_ability', 'save_success']));
    }
};
