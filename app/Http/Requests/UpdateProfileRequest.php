<?php

namespace App\Http\Requests;

use App\Enums\Language;
use App\Rules\BirthDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('birth_date')) {
            $this->merge(['birth_date' => BirthDate::normalize($this->input('birth_date'))]);
        }
    }

    public function rules(): array
    {
        return [
            'birth_date' => [
                'sometimes',
                'required',
                new BirthDate(),   // real date, 1900..today, at least the minimum age
            ],

            'language' => [
                'sometimes',
                'required',
                new Enum(Language::class),
            ],

            // western_zodiac_sign and chinese_zodiac_animal are NOT accepted from the app:
            // when birth_date changes the server recalculates them (see ZodiacCalculator).

            // The daily push is sent at 07:30 in this time zone, so the app must be able to update it
            // (the user travels or moves; DST rules are handled by the zone name itself).
            'timezone' => [
                'sometimes',
                'required',
                'timezone:all_with_bc',
            ],

            // Push notifications switch: true = on, false = off.
            'notifications_enabled' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ];
    }
}