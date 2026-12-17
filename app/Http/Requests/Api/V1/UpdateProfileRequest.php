<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\UpdateProfileData;
use App\Models\Profile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorization is done by the route's "can" middleware (policy)
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => mb_strtolower(trim($this->input('username')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'username' => [
                'required', 'string', 'min:3', 'max:30',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique(Profile::class, 'username')->ignore($this->route('profile')), // ignore the current profile when checking for uniqueness
            ],
            'bio' => ['nullable', 'string', 'max:160'],
        ];
    }

    public function toData(): UpdateProfileData
    {
        return new UpdateProfileData(
            username: $this->validated('username'),
            bio: $this->validated('bio'),
        );
    }
}