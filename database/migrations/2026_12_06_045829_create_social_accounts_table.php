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
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete(); // deleting the user removes the their link

            $table->string('provider', 30);
            $table->string('provider_user_id');
            $table->string('provider_email')->nullable();

            $table->timestamps();
            
            // same account can't be linked to two different users
            $table->unique(['provider', 'provider_user_id']);

            // A user links at most one account per provider.
            $table->unique(['user_id', 'provider']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
