<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\UpdatePostData;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `present` means the key must be sent (null is allowed), so clearing the
     * text is always a deliberate action, as with the profile PUT.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'body' => ['present', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function toData(): UpdatePostData
    {
        return new UpdatePostData($this->validated('body'));
    }
}