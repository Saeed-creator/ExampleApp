<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();

        // Runs every 15 minutes (every real time zone is a multiple of 15 minutes from UTC, so some run always
        // lands exactly on 07:30 local time). Each run notifies the users whose local time has just reached
        // FCM_DAILY_HOUR:FCM_DAILY_MINUTE (07:30), once a day each. withoutOverlapping(30) releases its lock
        // after 30 minutes, so a crashed run cannot block the schedule for a whole day.
        $schedule->command('predictions:notify')->everyFifteenMinutes()->withoutOverlapping(30);

        // Alert (log) when the next days have no predictions; remove expired login tokens.
        $schedule->command('predictions:check')->dailyAt('06:00');
        $schedule->command('sanctum:prune-expired --hours=24')->daily();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
