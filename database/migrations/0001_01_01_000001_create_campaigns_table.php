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

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {        
        Schema::dropIfExists('campaign_members');
        Schema::dropIfExists('campaigns');
    }
};
