<?php

namespace App\Http\Requests;

use App\Enums\Language;
use App\Rules\BirthDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Emails are stored in lower case, so the "unique" check must compare the lower-case value.
        // (Otherwise Jane@x.com passes validation next to jane@x.com and the database then crashes with a 500.)
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }

        // "1998-04-15T00:00:00Z" -> "1998-04-15"
        $this->merge(['birth_date' => BirthDate::normalize($this->input('birth_date'))]);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                Password::min(8),
            ],

            'language' => [
                'required',
                new Enum(Language::class),
            ],

            'timezone' => [
                'required',
                'timezone:all_with_bc',   // also old names some Android phones still report (Asia/Calcutta, Europe/Kiev...)
            ],
            'birth_date' => [
                'required',
                new BirthDate(),   // real date, 1900..today, at least the minimum age
            ],

            // western_zodiac_sign and chinese_zodiac_animal are NOT accepted from the app:
            // the server calculates them from birth_date (see ZodiacCalculator).
        ];
    }
}