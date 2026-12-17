<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\RegisterData;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize BEFORE validating, so the "unique" rules compare
     * "+256701234567" with "+256701234567" and not with "0701234567".
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $phone = $this->input('phone');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'phone' => is_string($phone) ? (Phone::normalize($phone) ?? $phone) : $phone,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable', 'required_without:phone', 'string', 'email:rfc', 'max:255',
                Rule::unique(User::class, 'email'),
            ],
            'phone' => [
                'nullable', 'required_without:email', 'string',
                'regex:/^\+[1-9]\d{6,14}$/',   // valid E.164 (invalid numbers stay raw and fail here)
                Rule::unique(User::class, 'phone'),
            ],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function toData(): RegisterData
    {
        return RegisterData::fromArray($this->validated());
    }

    public function deviceName(): string
    {
        return $this->validated('device_name') ?? 'mobile';
    }
}