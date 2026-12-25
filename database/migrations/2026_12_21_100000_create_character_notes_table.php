<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The diary on the character sheet: a character has many entries.
        Schema::create('character_notes', function (Blueprint $table) {
            $table->ulid('character_note_id')->primary();

            // A diary has no meaning without its character, so it goes with it.
            $table->foreignId('character_id')
                ->constrained('characters')
                ->cascadeOnDelete();

            $table->string('title', 150);
            $table->text('body')->nullable();

            // The ribbon, used as a filter. NULL = no ribbon. Plain string (not a database
            // enum), so adding a colour only changes App\Enums\NoteColor.
            $table->string('color', 20)->nullable();

            // The player's own date, sent by the web app. Not created_at: that's in UTC, which
            // can be a different day from the one on the player's calendar.
            $table->date('entry_date');

            $table->timestamps();

            // The only list query: one character's entries, newest first.
            $table->index(['character_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_notes');
    }
};
