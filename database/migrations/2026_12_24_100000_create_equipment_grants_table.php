<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which armor, shields and weapons a class, subclass or race is trained with. Rules data,
        // filled from equipment_proficiencies.csv. Nothing is stored per character: it's worked
        // out from their race and classes, so it can't get out of date.
        Schema::create('dnd_equipment_grants', function (Blueprint $table) {
            $table->id('equipment_grant_id');
            $table->string('ruleset', 4);
            $table->string('slug', 100); // our own name for the row, so seeding again updates it

            // Exactly one of the three is filled; the seeder checks that.
            $table->foreignId('class_id')->nullable()->constrained('dnd_classes', 'class_id')->cascadeOnDelete();
            $table->foreignId('subclass_id')->nullable()->constrained('dnd_subclasses', 'subclass_id')->cascadeOnDelete();
            $table->foreignId('race_id')->nullable()->constrained('dnd_races', 'race_id')->cascadeOnDelete();

            // An extra class gives less: a Fighter starts with heavy armor, multiclassing into
            // Fighter doesn't give it.
            $table->enum('applies_to', ['always', 'starting', 'multiclass'])->default('always');

            // Item categories: ["light-armor", "shield"].
            $table->json('armor');
            // Groups (App\Enums\WeaponGroup) and/or item slugs: ["simple", "longsword"]. Slugs, not
            // ids: the item catalog comes from dnd:sync-rules, which runs AFTER the seeders.
            $table->json('weapons');

            $table->timestamps();
            $table->unique(['ruleset', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dnd_equipment_grants');
    }
};
