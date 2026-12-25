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
         // Session table: this is where we store actual session entries and data
        Schema::create('game_sessions', function (Blueprint $table) {
            $table->ulid('session_id')->primary();

            $table->foreignUlid('campaign_id')
                ->constrained('campaigns', 'campaign_id')
                ->cascadeOnDelete();

            $table->unsignedSmallInteger('session_number');

            $table->string('title', 150)->nullable();
            $table->date('session_date');

            // Where the group physically met
            $table->string('real_world_location', 150)->nullable();
            
            $table->longText('notes')->nullable(); // personal notes that does not have any effect on the story
            $table->longText('session_summary')->nullable(); // Summary of what happened during the session
            $table->longText('ai_summary')->nullable(); // AI summary of the session

            // in_progress | done (App\Enums\SessionStatus). A string, not a DB enum, so adding a
            // status later is a code change only. "done" locks the session for everyone but admins.
            $table->string('status', 20)->default('in_progress');

            $table->timestamps();

            $table->unique(['campaign_id', 'session_number']);
        });


        //Session Event logs
        Schema::create('game_session_events', function (Blueprint $table) {
             $table->ulid('game_session_event_id')->primary();

             $table->foreignUlid('session_id')
                ->constrained('game_sessions', 'session_id')
                ->cascadeOnDelete();

            $table->string('log_type', 30)->default('general'); // General entry, Initiative, etc
            $table->string('log_characters', 100)->nullable(); // characters involve on the log
            $table->string('log_action', 255)->nullable(); // action done

            // Display order inside the session (1, 2, 3...). ULIDs sort by creation time,
            // which breaks as soon as someone drags a line to a new spot, so we keep an
            // explicit number. Not unique on purpose: a reorder rewrites every position in
            // one transaction and a unique index would trip over the half-way state.
            $table->unsignedInteger('position')->default(1);

            
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('round')->nullable(); // combat round
            $table->jsonb('details')->nullable(); // optional stuff
            
            //Add logged type in the future
            $table->datetime('logged_at')->nullable();
            
            $table->timestamps();

            // "All lines of a session in order" is THE query of this table.
            $table->index(['session_id', 'position']);
            $table->index(['session_id', 'log_type']);
        });


        // base table for Ingame locations
        Schema::create('forgotten_realms_location', function (Blueprint $table) {
            $table->ulid('location_id')->primary();

            $table->foreignUlid('campaign_id')
                ->constrained('campaigns', 'campaign_id')
                ->cascadeOnDelete();
            
            $table->string('name', 150);
            $table->string('type', 50)->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('campaign_id');
        });


        // base table for NPC table
        Schema::create('npcs', function(Blueprint $table){
            $table->ulid('npc_id')->primary();

            $table->foreignUlid('campaign_id')
                ->constrained('campaigns', 'campaign_id')
                ->cascadeOnDelete();

            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('campaign_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('npcs');
        Schema::dropIfExists('forgotten_realms_location');
        Schema::dropIfExists('game_session_events');
        Schema::dropIfExists('game_sessions');
    }
};
