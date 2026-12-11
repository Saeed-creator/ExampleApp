<?php

namespace App\Console\Commands;

use App\Models\Prediction;
use App\Models\User;
use App\Notifications\DailyPredictionReady;
use App\Services\FcmService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendDailyPredictionNotifications extends Command
{
    protected $signature = 'predictions:notify
                            {--at= : Local time of day (HH:MM, 24h) at which users are notified. Defaults to FCM_DAILY_HOUR:FCM_DAILY_MINUTE (07:30)}';

    protected $description = 'Send the "your daily prediction is ready" push to users whose local time has reached the notification time (07:30 by default)';

    public function handle(FcmService $fcm): int
    {
        if (! $fcm->isConfigured()) {
            $this->error('Firebase credentials not found. Set FIREBASE_CREDENTIALS in .env (see config/services.php).');

            return self::FAILURE;
        }

        $target = $this->targetMinuteOfDay();

        if ($target === null) {
            $this->error('Invalid --at value. Use HH:MM, for example --at=07:30');

            return self::FAILURE;
        }

        // The command runs every 15 minutes. A user is notified in the first run whose local time is inside
        // [target, target + window). The window also gives a second chance if a run was missed, or if the
        // prediction was only created a few minutes late. The database marker keeps it to once per day.
        $window = max(1, (int) config('services.fcm.daily_window_minutes', 30));

        $notified = 0;

        // Only users who have notifications switched ON and at least one registered device are worth looking at.
        User::query()
            ->where('notifications_enabled', true)
            ->whereHas('deviceTokens')
            ->chunkById(200, function ($users) use ($target, $window, &$notified) {
                foreach ($users as $user) {
                    if ($this->notifyIfDue($user, $target, $window)) {
                        $notified++;
                    }
                }
            });

        $this->info("Notified {$notified} user(s).");

        return self::SUCCESS;
    }

    /** Minutes after local midnight, e.g. 07:30 -> 450. Null when the option is malformed. */
    private function targetMinuteOfDay(): ?int
    {
        $at = $this->option('at');

        if ($at === null || $at === '') {
            $hour = (int) config('services.fcm.daily_hour', 7);
            $minute = (int) config('services.fcm.daily_minute', 30);

            return $hour * 60 + $minute;
        }

        if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', (string) $at, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    private function notifyIfDue(User $user, int $target, int $window): bool
    {
        try {
            $localNow = Carbon::now($user->timezone ?: 'UTC');
        } catch (Throwable) {
            return false; // unknown timezone: skip rather than guess
        }

        $minuteOfDay = $localNow->hour * 60 + $localNow->minute;

        if ($minuteOfDay < $target || $minuteOfDay >= $target + $window) {
            return false;
        }

        $date = $localNow->toDateString();

        $prediction = Prediction::query()->forUser($user, $date)->first();

        // Don't announce a prediction that doesn't exist (the app would show a 404).
        // The next run inside the window looks again.
        if (! $prediction) {
            return false;
        }

        // Claim today for this user in one atomic update: if two runs overlap, only one of them wins.
        $claimed = User::query()
            ->whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('daily_push_sent_on')->orWhere('daily_push_sent_on', '<', $date))
            ->update(['daily_push_sent_on' => $date]);

        if (! $claimed) {
            return false; // already sent today
        }

        try {
            $user->notify(new DailyPredictionReady($prediction));
        } catch (Throwable $e) {
            // One broken user/device must not stop the run for everybody else. Release today's claim
            // so the next run inside the window tries again.
            Log::error('Daily push failed for user '.$user->id.': '.$e->getMessage());
            User::query()->whereKey($user->id)->update(['daily_push_sent_on' => null]);

            return false;
        }

        return true;
    }
}
