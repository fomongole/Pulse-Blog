<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\LoginData;
use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toData(): LoginData
    {
        return new LoginData(
            login: $this->validated('login'),
            password: $this->validated('password'),
        );
    }

    public function deviceName(): string
    {
        return $this->validated('device_name') ?? 'mobile';
    }
}