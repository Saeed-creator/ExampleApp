<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\Prediction;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The daily push goes out at 07:30 in each user's own time zone, once a day. */
class PushScheduleTest extends TestCase
{
    use RefreshDatabase;

    private object $fcm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fcm = new class extends FcmService {
            public array $sent = [];
            public function isConfigured(): bool { return true; }
            public function send(string $deviceToken, string $title, string $body, array $data = []): bool
            {
                $this->sent[] = $deviceToken;
                return true;
            }
        };
        $this->app->instance(FcmService::class, $this->fcm);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** User born 1998-04-15 (aries / tiger) with a device, living in $timezone. */
    private function user(string $timezone, bool $notifications = true): User
    {
        $this->postJson('/api/register', [
            'name' => 'U', 'email' => strtolower(str_replace('/', '-', $timezone)).'@example.com', 'password' => 'secret-pass-1',
            'birth_date' => '1998-04-15', 'language' => 'en', 'timezone' => $timezone,
        ])->assertCreated();

        $user = User::orderByDesc('id')->first();
        $user->forceFill(['notifications_enabled' => $notifications])->save();
        DeviceToken::create(['user_id' => $user->id, 'token' => 'tok-'.$timezone, 'platform' => 'android']);

        return $user;
    }

    private function prediction(string $date): void
    {
        Prediction::firstOrCreate([
            'western_zodiac_sign' => 'aries', 'chinese_zodiac_animal' => 'tiger',
            'prediction_date' => $date, 'language' => 'en', 'access_level' => 'free',
        ], ['title' => 'Today', 'prediction_text' => 'Good things.']);
    }

    private function runAt(string $utc): void
    {
        Carbon::setTestNow($utc.' UTC');
        $this->artisan('predictions:notify')->assertSuccessful();
    }

    public function test_default_time_is_7_30(): void
    {
        $this->assertSame(7, config('services.fcm.daily_hour'));
        $this->assertSame(30, config('services.fcm.daily_minute'));
    }

    public function test_it_is_scheduled_every_15_minutes(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains($e->command, 'predictions:notify'));

        $this->assertCount(1, $events);
        $this->assertSame('*/15 * * * *', $events->first()->expression);
    }

    public function test_nobody_is_notified_before_7_30_local_time(): void
    {
        $this->user('UTC');
        $this->prediction('2026-11-17');

        $this->runAt('2026-11-17 07:15:00');
        $this->runAt('2026-11-17 07:00:00');

        $this->assertSame([], $this->fcm->sent);
    }

    public function test_users_are_notified_at_7_30_in_their_own_time_zone(): void
    {
        $this->user('Asia/Damascus');   // UTC+3 in November
        $this->user('Europe/Paris');    // UTC+1
        $this->user('America/New_York'); // UTC-5
        foreach (['2026-11-17', '2026-11-16'] as $d) { $this->prediction($d); }

        // 04:30 UTC = 07:30 Damascus, 05:30 Paris, 23:30 (previous day) New York
        $this->runAt('2026-11-17 04:30:00');
        $this->assertSame(['tok-Asia/Damascus'], $this->fcm->sent);

        // 06:30 UTC = 07:30 Paris
        $this->runAt('2026-11-17 06:30:00');
        $this->assertSame(['tok-Asia/Damascus', 'tok-Europe/Paris'], $this->fcm->sent);

        // 12:30 UTC = 07:30 New York
        $this->prediction('2026-11-17');
        $this->runAt('2026-11-17 12:30:00');
        $this->assertSame(['tok-Asia/Damascus', 'tok-Europe/Paris', 'tok-America/New_York'], $this->fcm->sent);
    }

    public function test_half_hour_and_45_minute_zones_get_it_at_their_own_7_30(): void
    {
        $this->user('Asia/Kolkata');    // UTC+5:30
        $this->user('Asia/Kathmandu');  // UTC+5:45
        $this->prediction('2026-11-17');

        $this->runAt('2026-11-17 01:45:00'); // Kathmandu 07:30 (Kolkata is still at 07:15)
        $this->assertSame(['tok-Asia/Kathmandu'], $this->fcm->sent);

        $this->runAt('2026-11-17 02:00:00'); // Kolkata 07:30 (Kathmandu already had its push)
        $this->assertSame(['tok-Asia/Kathmandu', 'tok-Asia/Kolkata'], $this->fcm->sent);
    }

    public function test_a_missed_run_is_made_up_inside_the_30_minute_window_but_not_later(): void
    {
        $this->user('UTC');
        $this->prediction('2026-11-17');

        $this->runAt('2026-11-17 08:00:00'); // window [07:30, 08:00) is over
        $this->assertSame([], $this->fcm->sent);

        $this->runAt('2026-11-17 07:45:00'); // still inside the window
        $this->assertSame(['tok-UTC'], $this->fcm->sent);
    }

    public function test_the_push_is_sent_only_once_a_day_even_with_several_runs_or_a_cache_wipe(): void
    {
        $user = $this->user('UTC');
        $this->prediction('2026-11-17');

        $this->runAt('2026-11-17 07:30:00');
        $this->artisan('cache:clear');
        $this->runAt('2026-11-17 07:45:00');
        $this->runAt('2026-11-17 07:30:00');

        $this->assertSame(['tok-UTC'], $this->fcm->sent);
        $this->assertSame('2026-11-17', substr((string) DB::table('users')->where('id', $user->id)->value('daily_push_sent_on'), 0, 10));
    }

    public function test_it_is_sent_again_the_next_day(): void
    {
        $this->user('UTC');
        $this->prediction('2026-11-17');
        $this->prediction('2026-11-18');

        $this->runAt('2026-11-17 07:30:00');
        $this->runAt('2026-11-18 07:30:00');

        $this->assertSame(['tok-UTC', 'tok-UTC'], $this->fcm->sent);
    }

    public function test_a_late_prediction_is_still_announced_inside_the_window(): void
    {
        $this->user('UTC');

        $this->runAt('2026-11-17 07:30:00'); // no prediction yet: nothing sent, nothing marked
        $this->assertSame([], $this->fcm->sent);

        $this->prediction('2026-11-17');
        $this->runAt('2026-11-17 07:45:00');
        $this->assertSame(['tok-UTC'], $this->fcm->sent);
    }

    public function test_users_with_notifications_switched_off_get_nothing(): void
    {
        $this->user('UTC', notifications: false);
        $this->prediction('2026-11-17');

        $this->runAt('2026-11-17 07:30:00');

        $this->assertSame([], $this->fcm->sent);
    }

    public function test_the_time_can_be_overridden_for_manual_runs(): void
    {
        $this->user('UTC');
        $this->prediction('2026-11-17');
        Carbon::setTestNow('2026-11-17 22:10:00 UTC');

        $this->artisan('predictions:notify', ['--at' => '22:00'])->assertSuccessful();
        $this->assertSame(['tok-UTC'], $this->fcm->sent);

        $this->artisan('predictions:notify', ['--at' => 'banana'])->assertFailed();
    }
}
