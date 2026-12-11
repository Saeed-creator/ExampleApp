<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PasswordResetCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VerifyResetCodeTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCode(string $email = 'jane@example.com'): string
    {
        $this->postJson('/api/register', [
            'name' => 'Jane', 'email' => $email, 'password' => 'secret-pass-1',
            'birth_date' => '1998-04-15', 'western_zodiac_sign' => 'aries',
            'chinese_zodiac_animal' => 'tiger', 'language' => 'en', 'timezone' => 'UTC',
        ])->assertCreated();

        return app(PasswordResetCodeService::class)->issue($email);
    }

    private function attempts(string $email = 'jane@example.com'): int
    {
        return (int) DB::table('password_reset_codes')->where('email', $email)->value('attempts');
    }

    public function test_right_code_answers_200_and_is_not_consumed(): void
    {
        $code = $this->userWithCode();

        $this->postJson('/api/verify-reset-code', ['email' => 'jane@example.com', 'code' => $code])
            ->assertOk()->assertJsonPath('message', 'Code is valid.');

        // Nothing changed: the code still exists and no attempt was used up.
        $this->assertSame(0, $this->attempts());

        // ...so the final reset with the same code still works.
        $this->postJson('/api/reset-password', ['email' => 'jane@example.com', 'code' => $code, 'password' => 'brand-new-pass'])
            ->assertOk();
    }

    public function test_wrong_code_answers_422_with_the_same_error_as_reset_and_uses_an_attempt(): void
    {
        $this->userWithCode();

        $verify = $this->postJson('/api/verify-reset-code', ['email' => 'jane@example.com', 'code' => '000000']);
        $reset = $this->postJson('/api/reset-password', ['email' => 'jane@example.com', 'code' => '000000', 'password' => 'brand-new-pass']);

        $verify->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertSame($reset->json('errors.code'), $verify->json('errors.code'));
        $this->assertSame(2, $this->attempts());
    }

    public function test_unknown_email_looks_the_same_as_a_wrong_code(): void
    {
        $this->postJson('/api/verify-reset-code', ['email' => 'nobody@example.com', 'code' => '123456'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_input_is_validated_and_never_crashes(): void
    {
        $this->postJson('/api/verify-reset-code', ['email' => 'jane@example.com', 'code' => '12'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/verify-reset-code', ['email' => ['a@b.com'], 'code' => '123456'])
            ->assertStatus(422);
        $this->postJson('/api/verify-reset-code', [])->assertStatus(422);
    }

    public function test_email_case_and_spaces_in_the_code_are_tolerated(): void
    {
        $code = $this->userWithCode();

        $this->postJson('/api/verify-reset-code', [
            'email' => 'Jane@Example.com', 'code' => substr($code, 0, 3).' '.substr($code, 3),
        ])->assertOk();
    }

    public function test_a_right_code_gives_its_attempt_back_but_wrong_guesses_keep_counting(): void
    {
        $code = $this->userWithCode();
        $service = app(PasswordResetCodeService::class);

        // 4 wrong guesses leave exactly one attempt...
        for ($i = 0; $i < 4; $i++) {
            $service->verify('jane@example.com', '000000'); // wrong guess (the real code is random)
        }
        $this->assertSame(4, $this->attempts());

        // ...the right code verified through the endpoint does not spend it...
        $this->postJson('/api/verify-reset-code', ['email' => 'jane@example.com', 'code' => $code])->assertOk();
        $this->assertSame(4, $this->attempts());

        // ...so the final reset still succeeds.
        $this->postJson('/api/reset-password', ['email' => 'jane@example.com', 'code' => $code, 'password' => 'brand-new-pass'])
            ->assertOk();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('brand-new-pass', User::first()->password));
    }

    public function test_code_is_dead_after_5_wrong_guesses_even_for_verify(): void
    {
        $code = $this->userWithCode();
        $service = app(PasswordResetCodeService::class);

        for ($i = 0; $i < 5; $i++) {
            $service->verify('jane@example.com', '000000');
        }

        $this->postJson('/api/verify-reset-code', ['email' => 'jane@example.com', 'code' => $code])
            ->assertStatus(422);
    }

    public function test_verify_is_throttled_with_429(): void
    {
        $statuses = [];
        for ($i = 0; $i < 7; $i++) {
            $statuses[] = $this->postJson('/api/verify-reset-code', ['email' => 'jane@example.com', 'code' => '000000'])->status();
        }

        $this->assertContains(429, $statuses);
    }
}
