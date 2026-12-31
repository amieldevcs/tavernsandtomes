<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * What dev users changed in the global compendium: one row per edited or deleted item, spell or
 * condition.
 *
 * Why not only change the dnd_ row itself: dnd:sync-rules writes every row again. It would undo each
 * edit and bring deleted rows back. With this table the sync can put our changes on top again.
 *
 * Rows are found by ruleset + slug, like the sync does, because a row that was deleted and imported
 * again gets a new id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rules_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // items, spells, conditions
            $table->string('ruleset', 4);
            $table->string('slug', 100);
            $table->string('name', 150); // so a deleted row can still be listed
            $table->boolean('is_deleted')->default(false);
            $table->json('changes'); // {"cost_cp": 500}: only the fields that were changed
            $table->json('original'); // the same fields as the rules have them, for "undo"
            // Who did it last. The change stays when that account goes.
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['type', 'ruleset', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rules_overrides');
    }
};
