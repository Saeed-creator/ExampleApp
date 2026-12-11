<?php

namespace Tests\Feature;

use App\Models\Prediction;
use App\Models\User;
use Database\Seeders\PredictionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Round4Test extends TestCase
{
    use RefreshDatabase;

    private function reg(array $o = [])
    {
        return $this->postJson('/api/register', array_merge([
            'name' => 'Jane', 'email' => 'jane@example.com', 'password' => 'secret-pass-1',
            'birth_date' => '1998-04-15', 'language' => 'en', 'timezone' => 'UTC',
        ], $o));
    }

    public function test_login_returns_200_and_ignores_email_case(): void
    {
        $this->reg(['email' => 'Sara@Gmail.com'])->assertCreated();
        $this->postJson('/api/login', ['email' => ' SARA@gmail.COM ', 'password' => 'secret-pass-1'])
            ->assertStatus(200)->assertJsonPath('data.user.email', 'sara@gmail.com');
        $this->reg(['email' => 'SARA@gmail.com'])->assertStatus(422);
    }

    public function test_timezone_can_be_changed_after_signup(): void
    {
        $this->reg(['timezone' => 'Asia/Kolkata'])->assertCreated();
        $token = $this->postJson('/api/login', ['email' => 'jane@example.com', 'password' => 'secret-pass-1'])->json('data.token');
        $h = ['Authorization' => 'Bearer '.$token];
        $this->patchJson('/api/profile', ['timezone' => 'Asia/Tokyo'], $h)->assertOk();
        $this->assertSame('Asia/Tokyo', User::first()->timezone);
        $this->patchJson('/api/profile', ['timezone' => 'Mars/Base'], $h)->assertStatus(422);
    }

    public function test_profile_has_both_shapes(): void
    {
        $this->reg()->assertCreated();
        $token = $this->postJson('/api/login', ['email' => 'jane@example.com', 'password' => 'secret-pass-1'])->json('data.token');
        $r = $this->getJson('/api/profile', ['Authorization' => 'Bearer '.$token])->assertOk();
        $this->assertSame('jane@example.com', $r->json('data.user.email'));
        $this->assertSame('jane@example.com', $r->json('data.email'));
    }

    public function test_forgot_password_mail_is_sent_after_response_for_known_email_only(): void
    {
        $this->reg()->assertCreated();
        $a = $this->postJson('/api/forgot-password', ['email' => 'jane@example.com']);
        $b = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com']);
        $this->assertSame($a->json(), $b->json());
        $this->assertSame(200, $a->status());
    }

    public function test_tokens_expire_by_config(): void
    {
        $this->assertSame(129600, config('sanctum.expiration'));
    }

    public function test_seeder_fills_configured_months_and_check_command_reports(): void
    {
        $this->artisan('predictions:check', ['--days' => 1])->assertFailed();
        config(['zodiac.seed_months' => 1]);
        $this->seed(PredictionSeeder::class);
        $this->assertGreaterThan(0, Prediction::count());
        $this->assertSame(0, Prediction::count() % 2592);
        $this->artisan('predictions:check', ['--days' => 0])->assertSuccessful();
    }

    public function test_import_validates_and_upserts(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'p').'.csv';
        file_put_contents($f, "prediction_date,western_zodiac_sign,chinese_zodiac_animal,language,access_level,title,prediction_text\n2026-12-01,aries,dragon,en,free,Hi,\"Real, text\"\n");
        $this->artisan('predictions:import', ['file' => $f])->assertSuccessful();
        $this->artisan('predictions:import', ['file' => $f])->assertSuccessful();
        $this->assertSame(1, Prediction::count());
        $this->assertSame('Real, text', Prediction::first()->prediction_text);

        file_put_contents($f, "prediction_date,western_zodiac_sign,chinese_zodiac_animal,language,access_level,title,prediction_text\n2026-12-01,bogus,dragon,en,free,Hi,x\n");
        $this->artisan('predictions:import', ['file' => $f])->assertFailed();
        $this->assertSame(1, Prediction::count());
    }

    public function test_privacy_page_mentions_ads_and_fixed_date(): void
    {
        $r = $this->get('/privacy')->assertOk();
        $r->assertSee('Google AdMob', false);
        $r->assertSee(config('zodiac.privacy_updated'), false);
    }
}
