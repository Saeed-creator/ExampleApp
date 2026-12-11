<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The local date on which the daily push was last sent to the user. Stored in the database
     * (not in the cache) so a redeploy or a cache wipe can never make the push go out twice.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('daily_push_sent_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('daily_push_sent_on');
        });
    }
};
