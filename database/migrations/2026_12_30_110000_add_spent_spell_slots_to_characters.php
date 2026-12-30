<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            // How many slots are used, per slot level: {"1": 2, "3": 1, "pact": 1}. How many there
            // are is never stored, that follows from the class and level. Null = nothing used.
            $table->json('spent_spell_slots')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('characters', fn (Blueprint $table) => $table->dropColumn('spent_spell_slots'));
    }
};
