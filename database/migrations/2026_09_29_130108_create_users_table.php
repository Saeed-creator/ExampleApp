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
        Schema::create('users', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->date('birth_date');
            $table->string('western_zodiac_sign', 20);
            $table->string('chinese_zodiac_animal', 20);
            $table->string('language', 5)->default('en');
            $table->string('access_level', 10)->default('free');
            $table->string('timezone')->default('UTC');
            $table->boolean('notifications_enabled')->default(true);
            // Local date on which the daily push was last sent (kept in the DB so a redeploy can't send it twice).
            $table->date('daily_push_sent_on')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
