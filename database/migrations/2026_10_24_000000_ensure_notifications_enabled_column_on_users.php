<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The notifications_enabled column was added by editing the original
     * create_users migration. A database that was migrated earlier (such as the
     * one on Railway) never runs that edit again, so it is added here, only
     * when it is missing. Databases created from scratch already have it.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'notifications_enabled')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notifications_enabled')->default(true)->after('timezone');
        });
    }

    public function down(): void
    {
        // Nothing to undo: the column belongs to the create_users migration.
    }
};
