<?php

namespace App\Services;

use App\DTOs\LoginData;
use App\DTOs\RegisterData;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthService
{
    public function register(RegisterData $data): User
    {
        return User::query()->create([
            'name' => $data->name,
            'email' => $data->email,
            'phone' => $data->phone,
            'password' => $data->password, // hashed by the model cast
        ]);
    }

    /**
     * Verify credentials. Used by BOTH the API (then issues a token)
     * and the Livewire login (then starts a session).
     *
     * @throws ValidationException
     */
    public function authenticate(LoginData $data): User
    {
        $user = $this->findByLogin($data->login);

        if ($user === null || ! Hash::check($data->password, $user->password)) {
            // Same message for "no such user" and "wrong password",
            // so attackers can't discover which accounts exist.
            throw ValidationException::withMessages([
                'login' => [trans('auth.failed')],
            ]);
        }

        return $user;
    }

    public function createToken(User $user, string $deviceName): string
    {
        return $user->createToken($deviceName)->plainTextToken;
    }

    public function revokeCurrentToken(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    private function findByLogin(string $login): ?User
    {
        $login = trim($login);

        if (str_contains($login, '@')) {
            return User::query()->where('email', mb_strtolower($login))->first();
        }

        $phone = Phone::normalize($login);

        return $phone === null
            ? null
            : User::query()->where('phone', $phone)->first();
    }
}