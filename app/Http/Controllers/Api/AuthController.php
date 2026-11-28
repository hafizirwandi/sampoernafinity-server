<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlockedEmail;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Issue a personal access token for the desktop app after checking the
     * user's credentials directly (no session involved, unlike the web login).
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        if (BlockedEmail::isBlocked($credentials['email'])) {
            throw ValidationException::withMessages([
                'email' => ['Email ini diblokir dan tidak bisa digunakan.'],
            ]);
        }

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi salah.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Akun ini sudah dinonaktifkan.'],
            ]);
        }

        $token = $user->createToken($credentials['device_name'] ?? 'desktop-app')->plainTextToken;
        LoginLog::record($user, 'desktop', 'password', $request);

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    /**
     * User plus their current entitlements (feature keys + active
     * subscriptions), so the desktop app can show only paid-for menus.
     */
    private function userPayload(User $user): array
    {
        return [...$user->toArray(), ...$user->entitlements()];
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
