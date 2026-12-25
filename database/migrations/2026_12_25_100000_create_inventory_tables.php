<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What the party and its characters own, and the money ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Now that campaigns exist, a campaign's own items can point at it (see the items migration).
        Schema::table('dnd_items', function (Blueprint $table) {
            $table->foreign('campaign_id')->references('campaign_id')->on('campaigns')->cascadeOnDelete();
        });

        // One table for the party AND the characters: giving an item away is then only a change of
        // owner, and nothing about the item (its +1, value, tags) can get lost on the way.
        Schema::create('owned_items', function (Blueprint $table) {
            $table->id();

            // The owner: exactly one of these two is filled (checked below).
            $table->foreignUlid('campaign_id')->nullable()
                ->constrained('campaigns', 'campaign_id')->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()
                ->constrained('characters')->cascadeOnDelete();

            // restrictOnDelete: an item somebody owns can't vanish from the catalog by accident.
            $table->foreignId('item_id')->constrained('dnd_items', 'item_id')->restrictOnDelete();
            // Vicious Battleaxe = item Battleaxe + magic type Vicious Weapon.
            $table->foreignId('magic_type_id')->nullable()
                ->constrained('dnd_items', 'item_id')->restrictOnDelete();
            // The +1, +2 or +3 of a weapon, armor or shield. 0 = none.
            $table->unsignedTinyInteger('bonus')->default(0);

            $table->unsignedInteger('quantity')->default(1);
            // Where it's worn (App\Enums\EquipmentSlot). NULL = in the bag. The potion pouch has no
            // slot of its own: it's simply every potion in the bag.
            $table->string('slot', 20)->nullable();
            $table->boolean('is_attuned')->default(false);

            // What ONE is worth, in copper. NULL = the catalog's price. Gems have their value here.
            $table->unsignedBigInteger('value_cp')->nullable();
            // Tags somebody added by hand: ["quest item", "unconsumable"].
            $table->json('tags')->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamps();

            // Not unique on item: two longswords can differ (one of them +1).
            $table->index('character_id');
            $table->index('campaign_id');
        });
        DB::statement('ALTER TABLE owned_items ADD CONSTRAINT owned_items_one_owner CHECK (num_nonnulls(campaign_id, character_id) = 1)');

        // Every change of money, of the party and of the characters.
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->ulid('ledger_entry_id')->primary();
            $table->foreignUlid('campaign_id')->constrained('campaigns', 'campaign_id')->cascadeOnDelete();
            // Whose purse. NULL = the party's.
            $table->foreignId('character_id')->nullable()->constrained('characters')->cascadeOnDelete();

            // NULL = outside a session.
            $table->foreignUlid('session_id')->nullable()
                ->constrained('game_sessions', 'session_id')->nullOnDelete();
            // The log line it comes from. Such an entry is changed by editing that line.
            $table->foreignUlid('event_id')->nullable()
                ->constrained('game_session_events', 'game_session_event_id')->cascadeOnDelete();
            // The two halves of a transfer share this id.
            $table->ulid('transfer_id')->nullable()->index();

            // Copper, + in and - out. Copper because it's the smallest coin: no fractions anywhere.
            $table->bigInteger('amount_cp');
            // The coins that came in (+) or went out (-): {"pp": -1, "gp": 7} paid 3 gp with a platinum
            // piece. 100 silver isn't 10 gold until it's exchanged, so the worth alone isn't enough.
            $table->json('coins')->nullable();
            $table->string('type', 20); // App\Enums\LedgerType
            $table->text('items')->nullable(); // "Rope × 2, Torch"
            $table->text('description')->nullable();
            $table->date('entry_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Party gold = the sum of these.
            $table->index(['campaign_id', 'character_id']);
        });

        // Which items a log line moved, so editing or deleting that line can put them back.
        Schema::create('session_item_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('event_id')
                ->constrained('game_session_events', 'game_session_event_id')->cascadeOnDelete();

            // What it was. Not the id of the owned_items row: that row is gone once a stack is
            // used up or merged into another one.
            $table->foreignId('item_id')->constrained('dnd_items', 'item_id')->restrictOnDelete();
            $table->foreignId('magic_type_id')->nullable()->constrained('dnd_items', 'item_id')->restrictOnDelete();
            $table->unsignedTinyInteger('bonus')->default(0);
            $table->unsignedBigInteger('value_cp')->nullable();
            $table->json('tags')->nullable();
            $table->string('note', 1000)->nullable();
            $table->unsignedInteger('quantity');

            // From and to: 'party', 'character' or NULL (from the world: looted; to nowhere: used up).
            $table->string('from_owner', 10)->nullable();
            $table->foreignId('from_character_id')->nullable()->constrained('characters')->cascadeOnDelete();
            $table->string('to_owner', 10)->nullable();
            $table->foreignId('to_character_id')->nullable()->constrained('characters')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_item_moves');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('owned_items');
        Schema::table('dnd_items', fn (Blueprint $table) => $table->dropForeign(['campaign_id']));
    }
};
