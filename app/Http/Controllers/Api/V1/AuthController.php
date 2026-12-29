<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly AuditLogger $audit) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ApiException::unauthorized('INVALID_CREDENTIALS', 'Email atau kata sandi salah.');
        }

        if (! $user->is_active) {
            throw ApiException::forbidden('ACCOUNT_INACTIVE', 'Akun ini sedang dinonaktifkan. Hubungi administrator.');
        }

        $device = $data['device_name'] ?? 'api-client';
        $token = $user->createToken($device)->plainTextToken;

        $this->audit->log('auth.login', "{$user->name} masuk melalui API ({$device}).", $user, ['device' => $device], 'user', $user->id, $user->name);

        return $this->respond([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Berhasil masuk.');
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => UserRole::Tamu,
            'is_active' => true,
        ]);

        $device = $data['device_name'] ?? 'api-client';
        $token = $user->createToken($device)->plainTextToken;

        $this->audit->log('auth.registered', "Akun tamu {$user->name} dibuat melalui API.", $user, null, 'user', $user->id, $user->name);

        return $this->respond([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Akun tamu berhasil dibuat.', 201);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->respond(new UserResource($request->user()), 'Profil pengguna.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }

        if ($user !== null) {
            $this->audit->log('auth.logout', "{$user->name} keluar melalui API.", $user, null, 'user', $user->id, $user->name);
        }

        return $this->respond(null, 'Berhasil keluar.');
    }
}
