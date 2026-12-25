<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The item catalog: every weapon, armor, accessory and other item in the rules. Shared by all
 * campaigns, like the other "dnd_" tables. The copy a character OWNS (custom name, +2, equipped,
 * attuned) will be its own table that points here.
 *
 * Two sorts of rows live in dnd_items:
 *  - real items: Battleaxe, Plate Armor, Ring of Protection, Potion of Healing
 *  - magic types (is_magic_type): Vicious Weapon, Flame Tongue... Nobody can hold "a Vicious
 *    Weapon": it's put ON a base item, and dnd_item_bases says which ones it fits.
 * Vicious Battleaxe = Battleaxe + Vicious Weapon, so we never store every combination.
 *
 * "+1 / +2 / +3" has no row: it will be a number on the owned item, so upgrading is one change.
 *
 * The file name keeps it with the other rules tables, before the characters table that will
 * need it, and after damage types, which it points at.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Versatile, Finesse, Thrown... and the 2024 weapon masteries (Topple, Nick...). One table
        // because both are "a named rule on a weapon with a description"; `type` tells them apart.
        Schema::create('dnd_weapon_properties', function (Blueprint $table) {
            $table->id('weapon_property_id');
            $table->string('ruleset', 4);
            $table->string('slug', 50);
            $table->enum('type', ['property', 'mastery'])->default('property');
            $table->string('property_name', 50);
            $table->text('description')->nullable();
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['ruleset', 'slug']);
        });

        // What every item has, whatever it is. Weapon and armor numbers are in their own tables
        // below, so a potion doesn't carry a dozen empty columns.
        Schema::create('dnd_items', function (Blueprint $table) {
            $table->id('item_id');
            $table->string('ruleset', 4);
            $table->string('slug', 100);
            $table->string('item_name', 150);

            // NULL = the shared catalog. Filled = one campaign's own item: homebrew, or its edited
            // version of a shared one. The foreign key is added in the inventory migration,
            // because the campaigns table doesn't exist yet when this file runs.
            $table->ulid('campaign_id')->nullable();
            // The shared item this one replaces inside that campaign. NULL = homebrew.
            $table->foreignId('replaces_item_id')->nullable()
                ->constrained('dnd_items', 'item_id')->cascadeOnDelete();

            // kind = which fields and card the app shows. category = the finer group for filters:
            // light-armor, ring, potion... A plain string, so adding one needs no schema change.
            $table->enum('kind', ['weapon', 'armor', 'accessory', 'other']);
            $table->string('category', 30);

            // Where it's worn, for an item whose category and name don't tell: homebrew "Stompers" are
            // boots. An EquipmentSlot; NULL = worked out by Inventory::slotsFor().
            $table->string('equip_slot', 20)->nullable();

            // NULL = no rarity (normal equipment). "varies" = depends on the version found.
            $table->enum('rarity', ['common', 'uncommon', 'rare', 'very_rare', 'legendary', 'artifact', 'varies', 'unique'])
                ->nullable(); // unique = one of a kind, made by the DM
            $table->boolean('is_magical')->default(false);

            $table->boolean('requires_attunement')->default(false);
            // Who may attune, when it's limited: "a paladin", "a spellcaster". NULL = anyone.
            $table->string('attunement_by', 255)->nullable();

            $table->boolean('is_magic_type')->default(false);
            // How a magic type names the finished item: "Vicious {item}" -> Vicious Battleaxe.
            // NULL when it isn't a magic type, or fits one base only (Dwarven Plate is the name).
            $table->string('name_pattern', 150)->nullable();

            // Normal weapons and armor have no description in the API, so it can be empty.
            $table->text('description')->nullable();
            // Only filled when the picture really loads; otherwise the app shows a category icon.
            $table->string('image_url', 255)->nullable();
            // A picture uploaded for a campaign's own item (path on the "public" disk). Wins over image_url.
            $table->string('image_path')->nullable();
            // Extra tags of a campaign's own item: ["food"]. See App\Services\Inventory\ItemTags.
            $table->json('tags')->nullable();

            // What it changes while equipped: [{"target": "ac", "type": "add", "value": 1}, ...].
            // The full format is checked in ItemCorrections and explained in the README.
            // JSON because it's a short list that is always read together with its item. NULL =
            // none known: the API only has bonuses as sentences, so we fill these in ourselves.
            $table->json('bonuses')->nullable();

            // In copper pieces, so prices can be compared and added up (1 gp = 100 cp).
            $table->unsignedInteger('cost_cp')->nullable();
            $table->decimal('weight', 8, 2)->nullable(); // pounds

            $table->string('source', 100)->nullable();
            $table->timestamps();

            // An edited version keeps the slug of the original, so proficiencies still recognise it.
            // nullsNotDistinct: Postgres normally sees two NULLs as different, which would allow
            // the same shared item twice.
            $table->unique(['ruleset', 'slug', 'campaign_id'])->nullsNotDistinct();
            // The item picker filters on these.
            $table->index(['ruleset', 'kind', 'category']);
        });

        // One row per real weapon. The item's id is also this table's key: that enforces "at most
        // one set of stats per item" without an extra id.
        Schema::create('dnd_weapon_stats', function (Blueprint $table) {
            $table->foreignId('item_id')->primary()
                ->constrained('dnd_items', 'item_id')
                ->cascadeOnDelete();

            // "Martial Melee" is these two together, so it needs no category of its own.
            $table->enum('weapon_class', ['simple', 'martial']);
            $table->enum('range_type', ['melee', 'ranged']);

            // Dice as text ("2d6"; the blowgun is a flat "1"). NULL: a net deals no damage.
            $table->string('damage_dice', 20)->nullable();
            // Versatile weapons, held in two hands.
            $table->string('two_handed_damage_dice', 20)->nullable();
            // nullOnDelete: dropping a damage type keeps the weapon.
            $table->foreignId('damage_type_id')
                ->nullable()
                ->constrained('dnd_damage_types', 'damage_type_id')
                ->nullOnDelete();

            // In feet. Beyond range_normal, up to range_long, an attack has disadvantage.
            $table->unsignedSmallInteger('range_normal')->nullable();
            $table->unsignedSmallInteger('range_long')->nullable();
            // Melee weapons that can also be thrown (dagger, handaxe).
            $table->unsignedSmallInteger('throw_range_normal')->nullable();
            $table->unsignedSmallInteger('throw_range_long')->nullable();
        });

        // Which properties a weapon has (many-to-many: a longbow has three).
        Schema::create('dnd_item_weapon_properties', function (Blueprint $table) {
            $table->foreignId('item_id')
                ->constrained('dnd_items', 'item_id')
                ->cascadeOnDelete();
            $table->foreignId('weapon_property_id')
                ->constrained('dnd_weapon_properties', 'weapon_property_id')
                ->cascadeOnDelete();

            // The pair is the key: a weapon has a property once.
            $table->primary(['item_id', 'weapon_property_id']);
            // "Which weapons have Finesse?" goes the other way round.
            $table->index('weapon_property_id');
        });

        // One row per real armor or shield. Light/medium/heavy/shield is the item's category.
        Schema::create('dnd_armor_stats', function (Blueprint $table) {
            $table->foreignId('item_id')->primary()
                ->constrained('dnd_items', 'item_id')
                ->cascadeOnDelete();

            // Armor: the AC it sets (18 for plate). A shield: the AC it adds (2).
            $table->unsignedTinyInteger('base_ac');
            // How much DEX counts: NULL = all of it (light), 2 = at most 2 (medium), 0 = none (heavy).
            $table->unsignedTinyInteger('max_dex_bonus')->nullable();
            $table->unsignedTinyInteger('strength_required')->nullable(); // NULL = no requirement
            $table->boolean('stealth_disadvantage')->default(false);
        });

        // Which base items a magic type can go on: Vicious Weapon -> every weapon. A table and not
        // a list on the item, because the picker asks both ways ("what fits this battleaxe?").
        Schema::create('dnd_item_bases', function (Blueprint $table) {
            $table->foreignId('magic_type_id')
                ->constrained('dnd_items', 'item_id')
                ->cascadeOnDelete();
            $table->foreignId('base_item_id')
                ->constrained('dnd_items', 'item_id')
                ->cascadeOnDelete();

            $table->primary(['magic_type_id', 'base_item_id']);
            $table->index('base_item_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Children first (foreign keys point at dnd_items and dnd_weapon_properties).
        Schema::dropIfExists('dnd_item_bases');
        Schema::dropIfExists('dnd_armor_stats');
        Schema::dropIfExists('dnd_item_weapon_properties');
        Schema::dropIfExists('dnd_weapon_stats');
        Schema::dropIfExists('dnd_items');
        Schema::dropIfExists('dnd_weapon_properties');
    }
};
