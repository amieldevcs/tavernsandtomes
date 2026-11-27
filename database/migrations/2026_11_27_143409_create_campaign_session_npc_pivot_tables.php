<?php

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
        // NPCs we encountered during the session
        Schema::create('session_npcs', function (Blueprint $table) {
            $table->foreignUlid('session_id')
                ->constrained('game_sessions', 'session_id')
                ->cascadeOnDelete();

            $table->foreignUlid('npc_id')
                ->constrained('npcs', 'npc_id')
                ->cascadeOndelete();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->timestamps();

            $table->primary(['session_id', 'npc_id']);
        });

        // InGame location of the characters
        Schema::create('session_locations', function (Blueprint $table) {
            $table->foreignUlid('session_id')
                ->constrained('sessions', 'session_id')
                ->cascadeOnDelete();

            $table->foreignUlid('location_id')
                ->constrained('locations', 'location_id')
                ->cascadeOnDelete();

            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->primary(['session_id', 'location_id']);
        });

        // Players present during the session
        Schema::create('session_participants', function (Blueprint $table) {
            $table->foreignUlid('session_id')
                ->constrained('sessions', 'session_id')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('character_id')
                ->constrained('characters', 'character_id')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->primary([
                'session_id',
                'user_id',
                'characcter_id'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('session_players');
        Schema::dropIfExists('session_locations');
        Schema::dropIfExists('session_npcs');
    }
};
