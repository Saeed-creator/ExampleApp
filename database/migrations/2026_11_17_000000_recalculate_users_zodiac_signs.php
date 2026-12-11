<?php

use App\Support\ZodiacCalculator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Until now the zodiac signs were saved exactly as the app sent them. From now on the server
     * calculates them from the birth date, so fix every existing user once. Users whose signs were
     * already right are not touched. Users without a usable birth date are skipped.
     */
    public function up(): void
    {
        DB::table('users')->orderBy('id')->chunkById(200, function ($users) {
            foreach ($users as $user) {
                try {
                    $signs = ZodiacCalculator::fromBirthDate((string) $user->birth_date);
                } catch (Throwable) {
                    continue;
                }

                if ($user->western_zodiac_sign !== $signs['western_zodiac_sign']
                    || $user->chinese_zodiac_animal !== $signs['chinese_zodiac_animal']) {
                    DB::table('users')->where('id', $user->id)->update($signs);
                }
            }
        });
    }

    public function down(): void
    {
        // The old values were client-supplied and cannot be restored.
    }
};
