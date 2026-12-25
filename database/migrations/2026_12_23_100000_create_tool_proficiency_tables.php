<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which tools a class or race gives. Rules data, shared by all campaigns, filled from
        // tool_proficiencies.csv.
        Schema::create('dnd_tool_grants', function (Blueprint $table) {
            $table->id('tool_grant_id');
            $table->string('ruleset', 4);
            $table->string('slug', 100); // our own name for the row, so seeding again updates it

            // Exactly one of the two is filled; the seeder checks that.
            $table->foreignId('class_id')->nullable()->constrained('dnd_classes', 'class_id')->cascadeOnDelete();
            $table->foreignId('race_id')->nullable()->constrained('dnd_races', 'race_id')->cascadeOnDelete();

            // A class gives less when it's taken as an extra class: a Bard starts with three
            // instruments, but multiclassing into Bard gives one.
            $table->enum('applies_to', ['always', 'starting', 'multiclass'])->default('always');

            // 0 = all the tools listed. Otherwise how many of them the player chooses.
            $table->unsignedTinyInteger('choose')->default(0);

            // Item slugs and/or group names (App\Enums\ToolGroup). Slugs, not ids: the item catalog
            // comes from dnd:sync-rules, which runs AFTER the seeders.
            $table->json('tools');

            $table->timestamps();
            $table->unique(['ruleset', 'slug']);
        });

        // What the player picked. Rows of a class or race the character no longer has are ignored,
        // not deleted, so the picks are back when it returns.
        Schema::create('character_tool_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained('characters')->cascadeOnDelete();
            $table->foreignId('tool_grant_id')->constrained('dnd_tool_grants', 'tool_grant_id')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('dnd_items', 'item_id')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['character_id', 'tool_grant_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_tool_choices');
        Schema::dropIfExists('dnd_tool_grants');
    }
};
