<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Неверный логин или пароль.']);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Учётная запись отключена.']);
        }

        $token = $user->createToken($data['device_name'] ?? 'mobile', ['*'], now()->addDays(30));

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => new UserResource($user->load('teams')),
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('teams'));
    }

    public function logout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_token' => ['nullable', 'string', 'max:512'],
        ]);

        if (! empty($data['device_token'])) {
            $request->user()->deviceTokens()->where('token', $data['device_token'])->delete();
        }

        $token = $request->user()->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json(['message' => 'ok']);
    }
}
