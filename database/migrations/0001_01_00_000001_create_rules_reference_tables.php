<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * More global rules data: damage types, conditions and spells. Same conventions as the
 * create_global_rules_tables migration: "dnd_" prefix, integer ids with custom names,
 * unique (ruleset, slug) so the importer can re-run without duplicating rows.
 *
 * Filled from the terminal with: php artisan dnd:sync-rules (it pulls from dnd5eapi.co).
 * The slugs are the API's "index" values (e.g. "fireball"), which is what makes re-imports
 * find the existing row.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Fire, Cold, Necrotic... Its own table (not a string on spells) so spells, monsters
        // and resistances can all point at the same row later.
        Schema::create('dnd_damage_types', function (Blueprint $table) {
            $table->id('damage_type_id');
            $table->string('ruleset', 4);
            $table->string('slug', 50);
            $table->string('damage_type_name', 50);
            $table->text('description')->nullable();
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['ruleset', 'slug']);
        });

        // Blinded, Grappled, Prone... Needed for the "status" quick log in sessions.
        Schema::create('dnd_conditions', function (Blueprint $table) {
            $table->id('condition_id');
            $table->string('ruleset', 4);
            $table->string('slug', 50);
            $table->string('condition_name', 50);
            $table->text('description');
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['ruleset', 'slug']);
        });

        Schema::create('dnd_spells', function (Blueprint $table) {
            $table->id('spell_id');
            $table->string('ruleset', 4);
            $table->string('slug', 100);
            $table->string('spell_name', 100);

            // 0 = cantrip, 1-9 = spell level.
            $table->unsignedTinyInteger('level');
            // Evocation, Abjuration... A plain string: there are only 8 schools and they have
            // no data of their own we need yet.
            $table->string('school', 50);

            // Free text as printed ("1 action", "1 bonus action", "1 minute"...): the wording
            // varies too much to be worth splitting into number + unit for now.
            // 255, not 100: 2024 reactions spell out their trigger ("Reaction, which you take
            // when you see a creature within 60 feet of yourself casting a spell..." = 136 chars).
            $table->string('casting_time', 255);
            $table->string('range', 255);
            // "V, S, M": the letters only. What the M stands for is in `material`.
            $table->string('components', 20);
            $table->text('material')->nullable();
            $table->string('duration', 255);
            $table->boolean('concentration')->default(false);
            $table->boolean('ritual')->default(false);

            $table->text('description');
            // "At Higher Levels" / "Using a Higher-Level Spell Slot".
            $table->text('higher_level')->nullable();

            // Only for spells that deal damage. nullOnDelete: dropping a damage type keeps the spell.
            $table->foreignId('damage_type_id')
                ->nullable()
                ->constrained('dnd_damage_types', 'damage_type_id')
                ->nullOnDelete();
            // "melee" / "ranged" for spell attacks, NULL for saves and utility spells.
            $table->string('attack_type', 20)->nullable();

            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['ruleset', 'slug']);
            // The spell picker filters by ruleset and level.
            $table->index(['ruleset', 'level']);
        });

        // Which classes have a spell on their list (many-to-many: Fireball is on the Sorcerer
        // AND Wizard lists, and the Wizard list has hundreds of spells).
        Schema::create('dnd_class_spells', function (Blueprint $table) {
            $table->foreignId('class_id')
                ->constrained('dnd_classes', 'class_id')
                ->cascadeOnDelete();
            $table->foreignId('spell_id')
                ->constrained('dnd_spells', 'spell_id')
                ->cascadeOnDelete();

            // The pair is the key: a spell is on a class's list once.
            $table->primary(['class_id', 'spell_id']);
            // "Which classes have this spell?" goes the other way round.
            $table->index('spell_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Children first (foreign keys point at the later tables).
        Schema::dropIfExists('dnd_class_spells');
        Schema::dropIfExists('dnd_spells');
        Schema::dropIfExists('dnd_conditions');
        Schema::dropIfExists('dnd_damage_types');
    }
};
