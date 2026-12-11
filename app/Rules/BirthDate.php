<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Carbon;

/**
 * A real calendar date (YYYY-MM-DD), not before 1900, not in the future,
 * and old enough (config zodiac.minimum_age, default 16).
 */
class BirthDate implements ValidationRule
{
    public const EARLIEST = '1900-01-01';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $date = is_string($value) ? Carbon::createFromFormat('!Y-m-d', $value, 'UTC') : false;
        } catch (\Throwable) {
            $date = false; // not a date at all ("hello", "15/04/1998", ...)
        }

        // createFromFormat rolls 2000-02-30 over to 2000-03-01: compare the text to catch that.
        if (! $date || $date->format('Y-m-d') !== $value) {
            $fail(__('app.birth_date_invalid'));

            return;
        }

        if ($date->lt(Carbon::parse(self::EARLIEST, 'UTC')) || $date->gt(Carbon::now('UTC')->startOfDay())) {
            $fail(__('app.birth_date_range'));

            return;
        }

        $minimumAge = (int) config('zodiac.minimum_age', 16);

        if ($minimumAge > 0 && $date->gt(Carbon::now('UTC')->startOfDay()->subYears($minimumAge))) {
            $fail(__('app.minimum_age', ['age' => $minimumAge]));
        }
    }

    /** "1998-04-15T00:00:00.000Z" or "1998-04-15 00:00:00" -> "1998-04-15"; anything else is left for the rule to reject. */
    public static function normalize(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})(?:[T ].*)?$/', trim($value), $m)) {
            return $m[1];
        }

        return $value;
    }
}
