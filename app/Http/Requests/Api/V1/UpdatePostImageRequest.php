<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class UpdatePostImageRequest extends FormRequest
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
            'caption' => ['present', 'nullable', 'string', 'max:255'],
        ];
    }

    public function caption(): ?string
    {
        return $this->validated('caption');
    }
}