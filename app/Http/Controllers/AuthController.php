<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Enums\AccessLevel;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\JsonResponse;
use App\Models\User;
use App\Support\ZodiacCalculator;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'message' => 'Login successful.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'birth_date' => $user->birth_date,
                    'western_zodiac_sign' => $user->western_zodiac_sign,
                    'chinese_zodiac_animal' => $user->chinese_zodiac_animal,
                    'language' => $user->language,
                    'access_level' =>  $user->access_level,
                    'timezone' => $user->timezone,
                    'notifications_enabled' => (bool) $user->notifications_enabled,
                ],
                'token' => $token,
            ],
        ], 200);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => Hash::make($data['password']),
            'birth_date' => $data['birth_date'],
            // Calculated here from the birth date: never trust the signs sent by the app.
            ...ZodiacCalculator::fromBirthDate($data['birth_date']),
            'language' => $data['language'],
            'access_level' => AccessLevel::FREE,
            'timezone' => $data['timezone'],
            'notifications_enabled' => true,
        ]);

        return response()->json([
            'message' => 'Registration successful.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'birth_date' => $user->birth_date,
                    'western_zodiac_sign' => $user->western_zodiac_sign,
                    'chinese_zodiac_animal' => $user->chinese_zodiac_animal,
                    'language' => $user->language,
                    'access_level' =>  $user->access_level,
                    'timezone' => $user->timezone,
                    'notifications_enabled' => (bool) $user->notifications_enabled,
                ],
            ],
        ], 201);
    }
       public function logout(Request $request): JsonResponse
    {
        $request->validate([
            'device_token' => ['nullable', 'string', 'max:512'],
        ]);

        // Stop pushes for this user on this device once they log out.
        if ($request->filled('device_token')) {
            $request->user()
                ->deviceTokens()
                ->where('token', $request->input('device_token'))
                ->delete();
        }

        $request->user()
            ->currentAccessToken()
            ->delete();
        return response()->json([
            'message' => 'Logged out successfully.'
        ]);
    }
    
}

