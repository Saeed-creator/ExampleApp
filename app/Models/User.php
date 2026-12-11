<?php

namespace App\Models;
use App\Enums\WesternZodiacSign;
use App\Enums\ChineseZodiacAnimal;
use App\Enums\AccessLevel;
use App\Enums\Language;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'birth_date',
        'western_zodiac_sign',
        'chinese_zodiac_animal',
        'language',
        'access_level',
        'timezone',
        'notifications_enabled',
    ];

    // Laravel 10 reads the $casts property (a casts() method is only used from Laravel 11).
    protected $casts = [
        'notifications_enabled' => 'boolean',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }
}
