<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\JsonResponse;
use App\Services\AccountDeletionService;
use App\Support\ZodiacCalculator;
use Illuminate\Http\Request;
class UserController extends Controller
{
    public function updateProfile(UpdateProfileRequest $request): JsonResponse {
        $user = $request->user();

        $data = $request->validated();

        // The signs always follow the birth date and are calculated here, never taken from the app.
        if (isset($data['birth_date'])) {
            $data += ZodiacCalculator::fromBirthDate($data['birth_date']);
        }

        $user->update($data);

        return response()->json([
            'message' => 'Profile updated successfully.',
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
        ]);
    }
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $profile = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'birth_date' => $user->birth_date,
            'western_zodiac_sign' => $user->western_zodiac_sign,
            'chinese_zodiac_animal' => $user->chinese_zodiac_animal,
            'language' => $user->language,
            'access_level' => $user->access_level,
            'timezone' => $user->timezone,
            'notifications_enabled' => (bool) $user->notifications_enabled,
        ];

        return response()->json([
            'message' => 'Profile retrieved successfully.',
            // data.user is the shape in the requirements (same as login, register and PATCH /profile).
            // The same fields stay directly under data too, so the app version that already reads
            // them there keeps working. New app code should read data.user.
            'data' => ['user' => $profile] + $profile,
        ]);
    }
    public function destroy(Request $request, AccountDeletionService $deletion): JsonResponse
    {
        $deletion->delete($request->user());
        return response()->json([
            'message' => 'Account deleted successfully.',
        ]);
    }
}