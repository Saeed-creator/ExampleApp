<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ZodiacCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ZodiacTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Jane', 'email' => 'jane@example.com', 'password' => 'secret-pass-1',
            'birth_date' => '1998-04-15', 'language' => 'en', 'timezone' => 'UTC',
        ], $override);
    }

    // ---- western sign: every boundary day ----

    public static function westernBoundaries(): array
    {
        return [
            ['2001-01-01', 'capricorn'], ['2001-01-19', 'capricorn'], ['2001-01-20', 'aquarius'],
            ['2001-02-18', 'aquarius'], ['2001-02-19', 'pisces'], ['2001-03-20', 'pisces'],
            ['2001-03-21', 'aries'], ['2001-04-19', 'aries'], ['2001-04-20', 'taurus'],
            ['2001-05-20', 'taurus'], ['2001-05-21', 'gemini'], ['2001-06-20', 'gemini'],
            ['2001-06-21', 'cancer'], ['2001-07-22', 'cancer'], ['2001-07-23', 'leo'],
            ['2001-08-22', 'leo'], ['2001-08-23', 'virgo'], ['2001-09-22', 'virgo'],
            ['2001-09-23', 'libra'], ['2001-10-22', 'libra'], ['2001-10-23', 'scorpio'],
            ['2001-11-21', 'scorpio'], ['2001-11-22', 'sagittarius'], ['2001-12-21', 'sagittarius'],
            ['2001-12-22', 'capricorn'], ['2001-12-31', 'capricorn'], ['2000-02-29', 'pisces'],
        ];
    }

    /** @dataProvider westernBoundaries */
    public function test_western_sign_on_every_boundary(string $date, string $sign): void
    {
        $this->assertSame($sign, ZodiacCalculator::westernSign($date)->value);
    }

    // ---- chinese animal: uses the real Chinese New Year, not 1 January ----

    public static function chineseCases(): array
    {
        return [
            // [birth date, animal]
            ['1900-01-30', 'pig'],      // before the 1900 new year (31 Jan) -> still 1899, Pig
            ['1900-01-31', 'rat'],      // the new year itself already belongs to the new animal
            ['1984-02-01', 'pig'],      // new year 1984 = 2 Feb
            ['1984-02-02', 'rat'],
            ['1995-01-30', 'dog'],      // new year 1995 = 31 Jan
            ['1995-01-31', 'pig'],
            ['1998-01-27', 'ox'],       // 1998 new year = 28 Jan: Jan 27 is still 1997 (Ox)
            ['1998-01-28', 'tiger'],
            ['1998-04-15', 'tiger'],
            ['2000-02-04', 'rabbit'],   // 2000 new year = 5 Feb
            ['2000-02-05', 'dragon'],
            ['2020-01-24', 'pig'],      // 2020 new year = 25 Jan
            ['2020-01-25', 'rat'],
            ['2024-02-09', 'rabbit'],   // 2024 new year = 10 Feb
            ['2024-02-10', 'dragon'],
            ['2025-01-29', 'snake'],
            ['2026-02-16', 'snake'],    // 2026 new year = 17 Feb
            ['2026-02-17', 'horse'],
            ['1947-01-21', 'dog'],      // 1947 new year = 22 Jan (early)
            ['1947-01-22', 'pig'],
            ['1954-02-02', 'snake'],    // 1954 new year = 3 Feb: 2 Feb is still 1953 (Snake)
            ['1954-02-03', 'horse'],
        ];
    }

    /** @dataProvider chineseCases */
    public function test_chinese_animal_follows_chinese_new_year(string $date, string $animal): void
    {
        $this->assertSame($animal, ZodiacCalculator::chineseAnimal($date)->value);
    }

    public function test_every_year_from_1900_gives_a_valid_pair_and_a_12_year_cycle(): void
    {
        $previous = null;
        for ($year = 1900; $year <= 2026; $year++) {
            $animal = ZodiacCalculator::chineseAnimal("$year-12-31");
            $this->assertSame(($year - 4) % 12, array_search($animal, \App\Enums\ChineseZodiacAnimal::cases(), true));
            $this->assertNotNull(ZodiacCalculator::westernSign("$year-06-15"));
        }
    }

    public function test_time_part_is_ignored(): void
    {
        $this->assertSame('tiger', ZodiacCalculator::chineseAnimal('1998-04-15T23:59:59Z')->value);
    }

    // ---- register: the server decides, the app's values are ignored ----

    public function test_register_calculates_the_signs_and_ignores_the_ones_sent(): void
    {
        $response = $this->postJson('/api/register', $this->payload([
            'birth_date' => '1998-04-15',
            'western_zodiac_sign' => 'scorpio',        // wrong on purpose
            'chinese_zodiac_animal' => 'monkey',       // wrong on purpose
        ]))->assertCreated();

        $response->assertJsonPath('data.user.western_zodiac_sign', 'aries')
            ->assertJsonPath('data.user.chinese_zodiac_animal', 'tiger');

        $user = User::first();
        $this->assertSame('aries', $user->western_zodiac_sign instanceof \BackedEnum ? $user->western_zodiac_sign->value : $user->western_zodiac_sign);
        $this->assertSame('tiger', $user->chinese_zodiac_animal instanceof \BackedEnum ? $user->chinese_zodiac_animal->value : $user->chinese_zodiac_animal);
    }

    public function test_register_works_without_sending_any_sign(): void
    {
        $this->postJson('/api/register', $this->payload(['birth_date' => '2000-02-04']))
            ->assertCreated()
            ->assertJsonPath('data.user.western_zodiac_sign', 'aquarius')
            ->assertJsonPath('data.user.chinese_zodiac_animal', 'rabbit');
    }

    public function test_register_accepts_an_iso_datetime_birth_date(): void
    {
        $this->postJson('/api/register', $this->payload(['birth_date' => '1998-04-15T00:00:00.000Z']))
            ->assertCreated()->assertJsonPath('data.user.birth_date', '1998-04-15');
    }

    // ---- profile update ----

    private function loggedIn(): string
    {
        $this->postJson('/api/register', $this->payload())->assertCreated();

        return $this->postJson('/api/login', ['email' => 'jane@example.com', 'password' => 'secret-pass-1'])
            ->assertSuccessful()->json('data.token');
    }

    public function test_changing_the_birth_date_recalculates_the_signs(): void
    {
        $token = $this->loggedIn();

        $this->withToken($token)->patchJson('/api/profile', ['birth_date' => '2000-12-25'])
            ->assertOk()
            ->assertJsonPath('data.user.western_zodiac_sign', 'capricorn')
            ->assertJsonPath('data.user.chinese_zodiac_animal', 'dragon');
    }

    public function test_the_app_cannot_set_the_signs_directly(): void
    {
        $token = $this->loggedIn(); // aries / tiger

        $this->withToken($token)->patchJson('/api/profile', [
            'western_zodiac_sign' => 'leo', 'chinese_zodiac_animal' => 'dog', 'language' => 'fr',
        ])->assertOk()
            ->assertJsonPath('data.user.western_zodiac_sign', 'aries')
            ->assertJsonPath('data.user.chinese_zodiac_animal', 'tiger')
            ->assertJsonPath('data.user.language', 'fr');
    }

    public function test_changing_only_the_language_keeps_the_signs(): void
    {
        $token = $this->loggedIn();

        $this->withToken($token)->patchJson('/api/profile', ['language' => 'de'])
            ->assertOk()->assertJsonPath('data.user.western_zodiac_sign', 'aries');
    }

    // ---- birth date validation ----

    public static function badBirthDates(): array
    {
        return [
            'not a date' => ['hello'],
            'impossible day' => ['2000-02-30'],
            'wrong format' => ['15/04/1998'],
            'before 1900' => ['1899-12-31'],
            'in the future' => ['2999-01-01'],
            'array' => [['1998-04-15']],
        ];
    }

    /** @dataProvider badBirthDates */
    public function test_bad_birth_dates_are_rejected_on_register_and_update(mixed $date): void
    {
        $this->postJson('/api/register', $this->payload(['birth_date' => $date]))
            ->assertStatus(422)->assertJsonValidationErrors('birth_date');
        $this->assertSame(0, User::count());

        $token = $this->loggedIn();
        $this->withToken($token)->patchJson('/api/profile', ['birth_date' => $date])
            ->assertStatus(422)->assertJsonValidationErrors('birth_date');
    }

    public function test_minimum_age_16_is_enforced_on_the_exact_birthday(): void
    {
        Carbon::setTestNow('2026-11-17 12:00:00');

        // turns 16 today: allowed. turns 16 tomorrow: rejected.
        $this->postJson('/api/register', $this->payload(['birth_date' => '2010-11-17']))->assertCreated();
        $this->postJson('/api/register', $this->payload(['email' => 'kid@example.com', 'birth_date' => '2010-11-18']))
            ->assertStatus(422)->assertJsonValidationErrors('birth_date');
    }

    public function test_minimum_age_can_be_changed_or_switched_off_in_config(): void
    {
        Carbon::setTestNow('2026-11-17 12:00:00');

        config(['zodiac.minimum_age' => 18]);
        $this->postJson('/api/register', $this->payload(['birth_date' => '2010-01-01']))->assertStatus(422);

        config(['zodiac.minimum_age' => 0]);
        $this->postJson('/api/register', $this->payload(['birth_date' => '2020-01-01']))->assertCreated();
    }

    // ---- existing users get fixed by the migration ----

    public function test_the_migration_fixes_existing_users_with_wrong_signs(): void
    {
        $this->postJson('/api/register', $this->payload())->assertCreated();
        DB::table('users')->where('id', User::first()->id)->update(['western_zodiac_sign' => 'leo', 'chinese_zodiac_animal' => 'dog']);
        DB::table('migrations')->where('migration', 'like', '%recalculate_users_zodiac_signs%')->delete();

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $row = DB::table('users')->first();
        $this->assertSame('aries', $row->western_zodiac_sign);
        $this->assertSame('tiger', $row->chinese_zodiac_animal);
    }
}
