<?php

declare(strict_types=1);


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Campaign table: only saves the name and the ruleset we're using
        Schema::create('campaigns', function (Blueprint $table) {
            $table->ulid('campaign_id')->primary();
            $table->string('campaign_name')->index();
            $table->string('ruleset')->default('2014');
            $table->text('description')->nullable();
            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete(); // deleting a user who ones campaigns is blocked instead of silently deleting campaigns

            $table->foreignId('assigned_dungeon_master')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // The party's guild: one per campaign, so two columns instead of a guilds table.
            // Both optional. The emblem is stored as a PATH on the "public" disk (not a URL),
            // like the character images; CampaignResource builds the URL.
            $table->string('guild_name', 100)->nullable();
            $table->string('guild_emblem_path')->nullable();

            $table->dateTime('campaign_start_date')->nullable();
            $table->dateTime('campaign_end_date')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('campaign_members', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignUlid('campaign_id')
                ->constrained('campaigns', 'campaign_id')
                ->cascadeOnDelete();
                
            $table->dateTime('joined_at')->nullable();
            $table->dateTime('left_at')->nullable();

            // Campaign specific stuff
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_story_writer')->default(false);

            // Added default: player
            $table->string('role', 20)->default('player');

            $table->timestamps();

            $table->unique(['campaign_id', 'user_id']);
        });

        // A character belongs to a player AND to one campaign: the same person can play a
        // different hero in each campaign. campaign_id is nullable so a character can exist
        // before it is assigned (e.g. drafting a sheet), and survives if the campaign goes away.
        Schema::create('characters', function (Blueprint $table) {
            $table->id();

            $table->string('character_name');

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignUlid('campaign_id')
                ->nullable()
                ->constrained('campaigns', 'campaign_id')
                ->nullOnDelete();

            // Race, class and subclass point at the global rules tables instead of free text, so a
            // character always matches a known race/class (and its features can be looked up).
            // restrictOnDelete: a race or class that characters use can't be deleted from the
            // rules data by accident.
            $table->foreignId('race_id')
                ->constrained('dnd_races', 'race_id')
                ->restrictOnDelete();
            $table->string('alignment', 100);

            // Languages the player set on the sheet, e.g. ["Common", "Orc"]. NULL = never changed,
            // so the sheet shows the ones the race's Languages trait names.
            $table->json('languages')->nullable();

            // Optional: players often write the backstory later.
            $table->longText('character_biography')->nullable();

            $table->foreignId('class_id')
                ->constrained('dnd_classes', 'class_id')
                ->restrictOnDelete();
            // Optional: most classes pick their subclass at level 3. If a subclass is removed
            // from the rules data, the character simply has none again.
            $table->foreignId('subclass_id')
                ->nullable()
                ->constrained('dnd_subclasses', 'subclass_id')
                ->nullOnDelete();

            // The six ability scores. One column each (not JSON) because they are always
            // present, always numbers, and we'll want to read/sort them directly.
            // 10 is the "average human" score, a sensible default.
            $table->unsignedTinyInteger('strength')->default(10);
            $table->unsignedTinyInteger('dexterity')->default(10);
            $table->unsignedTinyInteger('constitution')->default(10);
            $table->unsignedTinyInteger('intelligence')->default(10);
            $table->unsignedTinyInteger('wisdom')->default(10);
            $table->unsignedTinyInteger('charisma')->default(10);

            // Character level, 1-20. Decides which class features the sheet lists. The
            // proficiency bonus has no column: it follows from the level, so storing it too
            // could only make the two disagree (see Character::proficiencyBonus()).
            $table->unsignedTinyInteger('level')->default(1);

            // Hit points left. NULL = no damage recorded, so the character is at full health.
            $table->unsignedSmallInteger('current_hit_points')->nullable();
            // The maximum the player rolled. NULL = not entered, so the standard average for the
            // class, level and constitution counts. Read it through Character::maxHitPoints().
            $table->unsignedSmallInteger('max_hit_points')->nullable();

            // The character's own money, in copper pieces like item prices (1 gp = 100 cp).
            // Every change goes through App\Services\Inventory\Purse, which also writes the ledger.
            $table->bigInteger('money_cp')->default(0);
            // Which coins that is: {"gp": 12, "sp": 5}. money_cp is their worth, to compare and check
            // with. NULL = no money yet. See App\Services\Inventory\Coins.
            $table->json('coins')->nullable();

            // Lists of keys the character is proficient in, e.g. ["str", "con"] and
            // ["athletics", "perception"]. JSON because they are short, variable-length
            // lists that are always read together with the character.
            $table->json('saving_throw_proficiencies');
            $table->json('skill_proficiencies');
            // Expertise doubles the proficiency bonus on a skill (rogues, bards...). Every
            // key here is also in skill_proficiencies: expertise is "proficient, twice".
            $table->json('skill_expertise');
            // Same idea for saving throws. The core rules have no saving throw expertise,
            // but the table may grant it (homebrew, magic items), so the sheet supports it.
            $table->json('saving_throw_expertise');

            // Step 5 (images). We store the file's PATH on the "public" disk, not a URL:
            // the URL depends on APP_URL / the disk, so CharacterResource builds it when
            // sending. Both optional: a character can be made without pictures.
            $table->string('character_image_path')->nullable();   // full-body art
            $table->string('profile_picture_path')->nullable();   // small round avatar

            $table->timestamps();

            // One character per player per campaign. Unique (not just an index) so the database
            // itself refuses a second one, even if two create requests race each other.
            // Postgres treats NULLs as distinct, so unassigned characters (campaign_id null)
            // are not limited by this.
            $table->unique(['campaign_id', 'user_id']);
            $table->index('character_name');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {        
        Schema::dropIfExists('characters');
        Schema::dropIfExists('campaign_members');
        Schema::dropIfExists('campaigns');
    }
};
