<?php

namespace App\Services;

use App\DTOs\LoginData;
use App\DTOs\RegisterData;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthService
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function register(RegisterData $data): User
    {
        return DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => $data->name,
                'email' => $data->email,
                'phone' => $data->phone,
                'password' => $data->password, // hashed by the model cast
            ]);

            $user->setRelation('profile', $this->profiles->createFor($user));

            return $user;
        });
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(LoginData $data): User
    {
        $user = $this->findByLogin($data->login);

        if ($user === null || ! Hash::check($data->password, $user->password)) {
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
            return User::query()->with('profile')->where('email', mb_strtolower($login))->first();
        }

        $phone = Phone::normalize($login);

        return $phone === null
            ? null
            : User::query()->with('profile')->where('phone', $phone)->first();
    }
}