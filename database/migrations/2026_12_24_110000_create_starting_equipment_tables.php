<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Explorer's Pack and the like. Nobody carries "a pack" as one thing: it's a short way to
        // write a list of items, so it's not in dnd_items and gets unpacked when it's given.
        Schema::create('dnd_equipment_packs', function (Blueprint $table) {
            $table->id('equipment_pack_id');
            $table->string('ruleset', 4);
            $table->string('slug', 100);
            $table->string('pack_name', 100);
            $table->json('items'); // ["backpack", "torch*10"]: item slug * how many
            $table->timestamps();
            $table->unique(['ruleset', 'slug']);
        });

        // What a class starts with: a list of choices with options (a), (b)... Take one option of
        // every choice. A choice with a single option is simply given.
        Schema::create('dnd_starting_equipment', function (Blueprint $table) {
            $table->id('starting_equipment_id');
            $table->foreignId('class_id')->constrained('dnd_classes', 'class_id')->cascadeOnDelete();
            $table->unsignedTinyInteger('choice');
            $table->string('option', 1);

            // "a warhammer (if proficient)": a Cleric may only take it when their race or domain
            // gives the proficiency.
            $table->boolean('if_proficient')->default(false);
            // 2024 classes also start with gold, or take only gold.
            $table->unsignedSmallInteger('gold')->default(0);
            // Item slugs, packs, or "pick:martial" = the player picks one from a group (see
            // App\Enums\StartingItemGroup). "*20" = how many.
            $table->json('items');

            $table->timestamps();
            $table->unique(['class_id', 'choice', 'option']);
        });

        // What a character owns: their copy of a catalog item.
        Schema::create('character_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('characters')->cascadeOnDelete();
            // restrictOnDelete: an item somebody owns can't vanish from the catalog by accident.
            $table->foreignId('item_id')->constrained('dnd_items', 'item_id')->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->boolean('is_equipped')->default(false);
            $table->timestamps();

            // Not unique on item: later two longswords can differ (one of them +1).
            $table->index('character_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_items');
        Schema::dropIfExists('dnd_starting_equipment');
        Schema::dropIfExists('dnd_equipment_packs');
    }
};
