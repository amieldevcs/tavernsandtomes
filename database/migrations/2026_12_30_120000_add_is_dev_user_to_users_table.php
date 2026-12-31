<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Who may open the admin panel (/dev_admin). A flag on the normal users table, so there is one login
 * for both the web app and the panel.
 *
 * This is about the whole app. It has nothing to do with campaign_members.is_admin, which is about
 * one campaign.
 */
return new class extends Migration
{
    public function up(): void
    {
        // default(false): everybody who already has an account, and everybody who registers, has no access.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_dev_user')->default(false));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_dev_user'));
    }
};
