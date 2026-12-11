<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\PasswordResetCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email = 'jane@example.com', string $language = 'en'): void
    {
        $this->postJson('/api/register', [
            'name' => 'Jane', 'email' => $email, 'password' => 'secret-pass-1',
            'birth_date' => '1998-04-15', 'western_zodiac_sign' => 'aries',
            'chinese_zodiac_animal' => 'tiger', 'language' => $language, 'timezone' => 'Europe/Paris',
        ])->assertCreated();
    }

    private function login(string $email, string $password)
    {
        return $this->postJson('/api/login', compact('email', 'password'));
    }

    private function forgot(string $email = 'jane@example.com', array $headers = [])
    {
        $response = $this->postJson('/api/forgot-password', ['email' => $email], $headers);

        // The test client already ran the after-response work (the email). A real server handles one request
        // per process, but here the app lives on, so forget those callbacks or the next request would run them again.
        $prop = new \ReflectionProperty($this->app, 'terminatingCallbacks');
        $prop->setAccessible(true);
        $prop->setValue($this->app, []);

        return $response;
    }


    /** The code from the last email sent. */
    private function lastMail(): \Symfony\Component\Mime\Email
    {
        $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertNotEmpty($messages, 'no email was sent');

        return $messages[count($messages) - 1]->getOriginalMessage();
    }

    private function codeFromMail(): string
    {
        $body = html_entity_decode($this->lastMail()->getHtmlBody());
        $this->assertSame(1, preg_match('/letter-spacing:\s*8px[^>]*>(\d{6})</', $body, $m), 'code not found in email');

        return $m[1];
    }

    private function reset(string $code, string $password = 'brand-new-pass', string $email = 'jane@example.com', array $headers = [])
    {
        return $this->postJson('/api/reset-password', compact('email', 'code', 'password'), $headers);
    }

    // ---- the rate limiters that were missing ------------------------------------------------

    public function test_login_and_register_are_no_longer_always_429(): void
    {
        $this->register();
        $this->login('jane@example.com', 'secret-pass-1')->assertOk();
        $this->login('jane@example.com', 'wrong')->assertStatus(401);
        $this->post('/delete-account', ['email' => 'jane@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
    }

    public function test_login_is_throttled_after_5_wrong_attempts(): void
    {
        $this->register();
        for ($i = 0; $i < 5; $i++) {
            $this->login('jane@example.com', 'wrong')->assertStatus(401);
        }
        $this->login('jane@example.com', 'wrong')->assertStatus(429);
    }

    // ---- forgot password ---------------------------------------------------------------------

    public function test_forgot_answers_200_with_the_same_body_for_known_and_unknown_emails(): void
    {
        $this->register();

        $known = $this->forgot('jane@example.com')->assertOk();
        $unknown = $this->forgot('ghost@example.com')->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        $this->assertCount(1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
        $this->assertSame(1, DB::table('password_reset_codes')->count());
    }

    public function test_forgot_validates_the_email_format_only(): void
    {
        $this->forgot('not-an-email')->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/forgot-password', [])->assertStatus(422);
    }

    public function test_email_has_a_6_digit_code_in_the_users_saved_language(): void
    {
        $this->register('fr@example.com', 'fr');
        $this->forgot('fr@example.com')->assertOk();

        $mail = $this->lastMail();
        $this->assertSame('Votre code de réinitialisation du mot de passe', $mail->getSubject());
        $this->assertSame('fr@example.com', $mail->getTo()[0]->getAddress());
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->codeFromMail());
        $this->assertStringContainsString('Bonjour Jane,', html_entity_decode($mail->getHtmlBody()));
    }

    public function test_code_is_stored_hashed(): void
    {
        $this->register();
        $this->forgot();
        $code = $this->codeFromMail();

        $stored = DB::table('password_reset_codes')->value('code_hash');
        $this->assertNotSame($code, $stored);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($code, $stored));
    }

    public function test_same_email_cannot_be_flooded_with_codes(): void
    {
        $this->register();
        $this->forgot()->assertOk();
        $this->forgot()->assertOk(); // inside the cooldown: still 200, but no second email

        $this->assertCount(1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_forgot_is_throttled_with_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->forgot('ghost@example.com')->assertOk();
        }
        $this->forgot('ghost@example.com')->assertStatus(429);
    }

    // ---- reset with the code -----------------------------------------------------------------

    public function test_reset_with_the_code_changes_the_password_and_signs_out_everywhere(): void
    {
        $this->register();
        $oldToken = $this->login('jane@example.com', 'secret-pass-1')->json('data.token');
        $this->assertNotNull($oldToken);
        $this->forgot();

        $this->reset($this->codeFromMail())->assertOk()
            ->assertJsonPath('message', 'Password has been reset successfully.');

        $this->login('jane@example.com', 'secret-pass-1')->assertStatus(401);
        $this->login('jane@example.com', 'brand-new-pass')->assertOk();
        $this->assertSame(1, DB::table('personal_access_tokens')->count()); // only the fresh login
        $this->assertSame(0, DB::table('password_reset_codes')->count());
    }

    public function test_code_can_be_used_only_once(): void
    {
        $this->register();
        $this->forgot();
        $code = $this->codeFromMail();

        $this->reset($code)->assertOk();
        $this->reset($code, 'another-new-pass')->assertStatus(422)->assertJsonValidationErrors('code');
        $this->login('jane@example.com', 'brand-new-pass')->assertOk();
    }

    public function test_wrong_code_gives_422_and_the_password_is_unchanged(): void
    {
        $this->register();
        $this->forgot();
        $code = $this->codeFromMail();
        $wrong = $code === '000000' ? '111111' : '000000';

        $this->reset($wrong)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->login('jane@example.com', 'secret-pass-1')->assertOk();
    }

    public function test_code_is_dead_after_5_wrong_attempts(): void
    {
        $this->register();
        $this->forgot();
        $code = $this->codeFromMail();
        $wrong = $code === '000000' ? '111111' : '000000';

        // Call the service directly: the HTTP throttle would hide this limit.
        $codes = app(PasswordResetCodeService::class);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($codes->verify('jane@example.com', $wrong));
        }
        $this->assertFalse($codes->verify('jane@example.com', $code), 'right code must be refused after 5 wrong tries');
        $this->reset($code)->assertStatus(422);
    }

    public function test_expired_code_is_rejected(): void
    {
        $this->register();
        $this->forgot();
        $code = $this->codeFromMail();

        $this->travel(11)->minutes();
        $this->reset($code)->assertStatus(422);
    }

    public function test_requesting_a_new_code_replaces_the_old_one(): void
    {
        $this->register();
        $this->forgot();
        $first = $this->codeFromMail();

        Cache::flush(); // skip the resend cooldown
        $this->forgot();
        $second = $this->codeFromMail();

        if ($first !== $second) {
            $this->reset($first)->assertStatus(422);
        }
        $this->reset($second)->assertOk();
    }

    public function test_unknown_email_and_malformed_input(): void
    {
        $this->reset('123456', 'brand-new-pass', 'ghost@example.com')->assertStatus(422)->assertJsonValidationErrors('code');

        $this->register();
        $this->reset('12ab56')->assertStatus(422)->assertJsonValidationErrors('code');
        $this->reset('12345')->assertStatus(422)->assertJsonValidationErrors('code');
        $this->forgot();
        $this->reset($this->codeFromMail(), 'short')->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_email_case_and_code_spaces_are_tolerated(): void
    {
        $this->register();
        $this->forgot('JANE@Example.com');
        $code = $this->codeFromMail();

        $this->reset(substr($code, 0, 3).' '.substr($code, 3), 'brand-new-pass', 'Jane@EXAMPLE.com')->assertOk();
    }

    public function test_wrong_code_message_follows_accept_language(): void
    {
        $res = $this->reset('123456', 'brand-new-pass', 'ghost@example.com', ['Accept-Language' => 'es']);
        $res->assertStatus(422);
        $this->assertStringContainsString('código de verificación', $res->json('errors.code.0'));

        $res = $this->reset('123456', 'brand-new-pass', 'ghost@example.com', ['Accept-Language' => 'de-DE,de;q=0.9']);
        $this->assertStringContainsString('Bestätigungscode', $res->json('errors.code.0'));
    }

    public function test_reset_is_throttled_with_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->reset('123456', 'brand-new-pass', 'ghost@example.com')->assertStatus(422);
        }
        $this->reset('123456', 'brand-new-pass', 'ghost@example.com')->assertStatus(429);
    }

    public function test_deleting_the_account_removes_a_pending_code(): void
    {
        $this->register();
        $token = $this->login('jane@example.com', 'secret-pass-1')->json('data.token');
        $this->forgot();
        $this->assertSame(1, DB::table('password_reset_codes')->count());

        $this->deleteJson('/api/profile', [], ['Authorization' => "Bearer $token"])->assertOk();

        $this->assertSame(0, User::count());
        $this->assertSame(0, DB::table('password_reset_codes')->count());
        $this->assertSame(0, DeviceToken::count());
    }

    // ---- public pages (they need config/zodiac.php and lang/en/app.php) --------------------

    public function test_public_pages_render_with_real_values_not_blanks_or_raw_keys(): void
    {
        config(['zodiac.support_email' => 'help@zodiac.test']);

        foreach (['/privacy', '/terms', '/support', '/delete-account'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/support')->assertSee('help@zodiac.test', false);
        $this->get('/privacy')->assertSee('verification code', false)->assertSee('under 16', false);
        $this->get('/terms')->assertSee('at least 16 years old', false);

        $this->register();
        $this->post('/delete-account', ['email' => 'jane@example.com', 'password' => 'secret-pass-1'])
            ->assertOk()->assertSee('Account deleted')->assertDontSee('app.delete_done_title');
        $this->assertSame(0, User::count());
    }
}
