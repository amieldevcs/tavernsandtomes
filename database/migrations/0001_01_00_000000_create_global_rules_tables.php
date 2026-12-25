<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The "global database": D&D rules reference data (classes, subclasses, their features,
 * races and backgrounds). Unlike campaigns/sessions, these rows belong to nobody: every
 * campaign reads the same data, and it is filled by seeders, not by users.
 *
 * Conventions used in every table below:
 * - Tables are prefixed "dnd_" so rules data is easy to tell apart from app data
 *   (and because "classes" would map to a PHP model called "Class", a reserved word).
 * - Plain auto-increment ids with custom key names (class_id, race_id...). ULIDs are used
 *   for user content because they're safe to expose and generate anywhere; this data is
 *   small, seeded once, and joined a lot, so a compact integer key is the simpler fit.
 * - "slug" (e.g. "eldritch-knight") is a stable, human-readable key for seeders to
 *   updateOrCreate on, so re-seeding never duplicates rows or breaks ids.
 * - "ruleset" ('2014' or '2024', same values as campaigns.ruleset) on the top-level tables,
 *   because the two Player's Handbooks define the same class differently (e.g. Ranger
 *   "knows" spells in 2014 but "prepares" them in 2024). Child tables (subclass, features)
 *   inherit the ruleset through their parent.
 * - "source" records where a row comes from (e.g. "SRD 5.1", "PHB 2024"), which matters
 *   for licensing: only SRD content can be shipped freely.
 */
return new class extends Migration
{
    // Ability keys, identical to App\Enums\Ability values, so the API speaks one language.
    private const ABILITIES = ['str', 'dex', 'con', 'int', 'wis', 'cha'];

    /*
     * How a class (or subclass) adds to the multiclass spell-slot level:
     * - full      Bard, Cleric, Druid, Sorcerer, Wizard: class level counts in full.
     * - half      Paladin, Ranger: half the level (rounded DOWN in 2014, UP in 2024).
     * - artificer Artificer: half the level, always rounded UP (so it gets slots at level 1,
     *             unlike 2014 Paladin/Ranger). Separate from "half" because of that rounding.
     * - third     Eldritch Knight, Arcane Trickster: a third of the level, rounded down.
     *             This is a SUBCLASS property (a plain Fighter/Rogue doesn't cast).
     * - pact      Warlock: Pact Magic slots are tracked separately and do NOT add to the
     *             shared spell-slot level at all.
     * - none      no spellcasting.
     */
    private const CASTER_TYPES = ['full', 'half', 'artificer', 'third', 'pact', 'none'];

    /*
     * How the caster gets their spells for the day:
     * - known     a fixed list learned on level-up (2014 Bard, Ranger, Sorcerer, Warlock,
     *             Eldritch Knight, Arcane Trickster).
     * - prepared  picks from the whole class list after a long rest (Cleric, Druid,
     *             Paladin, Wizard, Artificer; in 2024 every class prepares).
     */
    private const SPELL_PREPARATION = ['known', 'prepared'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dnd_classes', function (Blueprint $table) {
            $table->id('class_id');
            $table->string('ruleset', 4)->default('2014');
            $table->string('slug', 100);
            $table->string('class_name', 100);
            $table->text('description')->nullable();

            // The die size only (6, 8, 10 or 12); "d" is added when displayed.
            $table->unsignedTinyInteger('hit_die');

            // The class level at which the subclass is chosen. Differs per class in 2014
            // (Cleric 1, Wizard 2, Fighter 3), always 3 in 2024. The subclasses themselves
            // live in dnd_subclasses (one class -> many subclasses).
            $table->unsignedTinyInteger('subclass_level')->default(3);

            // Spellcasting. Non-casters get caster_type 'none' and NULL for the other two.
            // enum() on Postgres is a varchar with a CHECK constraint, so the database
            // itself rejects a typo like 'hlaf'.
            $table->enum('caster_type', self::CASTER_TYPES)->default('none');
            $table->enum('spellcasting_ability', self::ABILITIES)->nullable();
            $table->enum('spell_preparation', self::SPELL_PREPARATION)->nullable();

            $table->string('source', 100)->nullable();
            $table->timestamps();

            // One "wizard" per ruleset; the 2014 and 2024 Wizards are separate rows.
            $table->unique(['ruleset', 'slug']);
            $table->unique(['ruleset', 'class_name']);
        });

        Schema::create('dnd_subclasses', function (Blueprint $table) {
            $table->id('subclass_id');

            // Deleting a class takes its subclasses with it: they can't exist on their own.
            $table->foreignId('class_id')
                ->constrained('dnd_classes', 'class_id')
                ->cascadeOnDelete();

            $table->string('slug', 100);
            $table->string('subclass_name', 100);
            $table->text('description')->nullable();

            // Only set when the SUBCLASS grants spellcasting the class doesn't have
            // (Eldritch Knight, Arcane Trickster => 'third', 'int', 'known').
            // NULL means "same as the parent class".
            $table->enum('caster_type', self::CASTER_TYPES)->nullable();
            $table->enum('spellcasting_ability', self::ABILITIES)->nullable();
            $table->enum('spell_preparation', self::SPELL_PREPARATION)->nullable();

            $table->string('source', 100)->nullable();
            $table->timestamps();

            // Names are unique within a class, not globally (the ruleset comes from the class).
            $table->unique(['class_id', 'slug']);
            $table->unique(['class_id', 'subclass_name']);
        });

        Schema::create('dnd_class_features', function (Blueprint $table) {
            $table->id('class_feature_id');

            $table->foreignId('class_id')
                ->constrained('dnd_classes', 'class_id')
                ->cascadeOnDelete();

            $table->string('feature_name', 150);
            // Class level (1-20) at which the feature is gained.
            $table->unsignedTinyInteger('class_level');
            // text, not string: feature descriptions are often several paragraphs.
            $table->text('description');

            $table->timestamps();

            // The same feature can appear at several levels (Ability Score Improvement at
            // 4, 8, 12...), so the level is part of what makes a row unique.
            $table->unique(['class_id', 'feature_name', 'class_level']);
            // The common query: "features of class X up to level N".
            $table->index(['class_id', 'class_level']);
        });

        Schema::create('dnd_subclass_features', function (Blueprint $table) {
            $table->id('subclass_feature_id');

            $table->foreignId('subclass_id')
                ->constrained('dnd_subclasses', 'subclass_id')
                ->cascadeOnDelete();

            $table->string('feature_name', 150);
            // The CLASS level at which it's gained (Champion's Improved Critical is level 3 =
            // Fighter level 3), so it can be merged with class features on one timeline.
            $table->unsignedTinyInteger('subclass_level');
            $table->text('description');

            $table->timestamps();

            $table->unique(['subclass_id', 'feature_name', 'subclass_level']);
            $table->index(['subclass_id', 'subclass_level']);
        });

        // "Races" in 2014, renamed "Species" in the 2024 PHB; same concept, one table.
        Schema::create('dnd_races', function (Blueprint $table) {
            $table->id('race_id');
            $table->string('ruleset', 4)->default('2014');
            $table->string('slug', 100);
            $table->string('race_name', 100);

            // Subraces are races with a parent: "Dwarf (Hill)" -> "Dwarf". A subrace gets its
            // parent's features plus its own, so shared traits (Darkvision...) are stored once.
            // nullOnDelete: removing a parent leaves the subrace as a standalone race instead of
            // silently deleting it.
            $table->foreignId('parent_race_id')
                ->nullable()
                ->constrained('dnd_races', 'race_id')
                ->nullOnDelete();

            // Can a player pick this in character creation? False for "group" rows that exist
            // only to hold shared traits: in 2014 you pick "Dwarf (Hill)", never plain "Dwarf".
            $table->boolean('is_selectable')->default(true);

            $table->text('description')->nullable();
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['ruleset', 'slug']);
            $table->unique(['ruleset', 'race_name']);
            // Character creation lists the selectable races of one ruleset.
            $table->index(['ruleset', 'is_selectable']);
        });

        // A race has several traits (Darkvision, Fey Ancestry, Trance...), so features are
        // their own table (one race -> many features) instead of one column on dnd_races.
        Schema::create('dnd_race_features', function (Blueprint $table) {
            $table->id('race_feature_id');

            $table->foreignId('race_id')
                ->constrained('dnd_races', 'race_id')
                ->cascadeOnDelete();

            $table->string('feature_name', 150);
            $table->text('description');
            $table->timestamps();

            $table->unique(['race_id', 'feature_name']);
        });

        Schema::create('dnd_backgrounds', function (Blueprint $table) {
            $table->id('background_id');
            $table->string('ruleset', 4)->default('2014');
            $table->string('slug', 100);
            $table->string('background_name', 100);
            $table->text('background_description')->nullable();
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['ruleset', 'slug']);
            $table->unique(['ruleset', 'background_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Children first: Postgres refuses to drop a table another table's foreign key
        // still points at.
        Schema::dropIfExists('dnd_backgrounds');
        Schema::dropIfExists('dnd_race_features');
        Schema::dropIfExists('dnd_races');
        Schema::dropIfExists('dnd_subclass_features');
        Schema::dropIfExists('dnd_class_features');
        Schema::dropIfExists('dnd_subclasses');
        Schema::dropIfExists('dnd_classes');
    }
};
