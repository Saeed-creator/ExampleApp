<?php

namespace App\Console\Commands;

use App\Enums\AccessLevel;
use App\Enums\ChineseZodiacAnimal;
use App\Enums\Language;
use App\Enums\WesternZodiacSign;
use App\Models\Prediction;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class CheckPredictions extends Command
{
    protected $signature = 'predictions:check {--days= : How many days ahead must be complete (default PREDICTIONS_MIN_DAYS_AHEAD, 3)}';

    protected $description = 'Alert (error log + non-zero exit) when the next days do not have a full set of predictions';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('zodiac.min_days_ahead', 3));
        $expected = count(WesternZodiacSign::cases()) * count(ChineseZodiacAnimal::cases())
            * count(Language::cases()) * count(AccessLevel::cases());

        $problems = [];

        // Start from "yesterday UTC" ... up to N days ahead, so every time zone is covered.
        for ($i = 0; $i <= $days; $i++) {
            $date = Carbon::now('UTC')->addDays($i)->toDateString();
            $have = Prediction::query()->whereDate('prediction_date', $date)->count();

            if ($have < $expected) {
                $problems[] = "{$date}: {$have}/{$expected} predictions";
            }
        }

        if ($problems === []) {
            $this->info("OK: predictions are complete for the next {$days} day(s).");

            return self::SUCCESS;
        }

        $message = 'Predictions are missing: '.implode('; ', $problems);
        $this->error($message);
        Log::error($message);

        return self::FAILURE;
    }
}
