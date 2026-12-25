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
        Schema::table('users', function (Blueprint $table) {
            // foreignUlid() because campaigns.campaign_id is a ULID (string), not an integer.
            // nullable() because a brand-new user has no campaign yet.
            // nullOnDelete() clears the pointer on a HARD delete. Campaigns are SOFT deleted,
            // which never fires this rule, so resolveCurrentCampaign() guards that case too.
            $table->foreignUlid('current_campaign_id')
                ->nullable()
                ->after('remember_token')
                ->constrained('campaigns', 'campaign_id')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_campaign_id');
        });
    }
};
