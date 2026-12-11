<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regression tests for bugs found when reviewing the whole project.
 */
class ProjectAuditTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $email): array
    {
        return [
            'name' => 'Jane', 'email' => $email, 'password' => 'secret-pass-1',
            'birth_date' => '1998-04-15', 'western_zodiac_sign' => 'aries',
            'chinese_zodiac_animal' => 'tiger', 'language' => 'en', 'timezone' => 'UTC',
        ];
    }

    public function test_login_ignores_email_letter_case_and_spaces(): void
    {
        $this->postJson('/api/register', $this->payload('jane@example.com'))->assertCreated();

        $this->postJson('/api/login', ['email' => 'Jane@Example.com', 'password' => 'secret-pass-1'])
            ->assertSuccessful();
        $this->postJson('/api/login', ['email' => ' JANE@example.com ', 'password' => 'secret-pass-1'])
            ->assertSuccessful();
    }

    public function test_registering_the_same_email_in_other_letter_case_is_a_422_not_a_500(): void
    {
        $this->postJson('/api/register', $this->payload('jane@example.com'))->assertCreated();

        $this->postJson('/api/register', $this->payload('Jane@Example.com'))
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertSame(1, User::count());
    }

    public function test_an_array_instead_of_an_email_never_causes_a_500(): void
    {
        foreach (['/api/login', '/api/forgot-password', '/api/reset-password'] as $url) {
            $this->postJson($url, ['email' => ['a@b.com'], 'password' => 'x', 'code' => '123456'])
                ->assertStatus(422);
        }
    }

    public function test_behind_a_proxy_each_visitor_is_limited_by_their_own_ip(): void
    {
        // Railway-style: the connection comes from one proxy, the real client is in X-Forwarded-For.
        // If the proxy is not trusted, every user shares one IP and the 11th login in a minute is a 429.
        for ($i = 1; $i <= 12; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => "203.0.113.$i"])
                ->postJson('/api/login', ['email' => "user$i@example.com", 'password' => 'wrong-pass'])
                ->assertStatus(401);
        }
    }

    public function test_notifications_column_exists_on_a_database_migrated_before_it_was_added(): void
    {
        // Pretend the database was migrated before the column existed.
        Schema::table('users', fn ($t) => $t->dropColumn('notifications_enabled'));
        DB::table('migrations')->where('migration', 'like', '%ensure_notifications_enabled%')->delete();
        $this->assertFalse(Schema::hasColumn('users', 'notifications_enabled'));

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertTrue(Schema::hasColumn('users', 'notifications_enabled'));
    }
}
