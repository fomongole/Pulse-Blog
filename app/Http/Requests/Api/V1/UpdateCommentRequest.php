<?php

namespace App\Http\Requests\Api\V1;

use App\Services\CommentService;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateCommentRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:'.CommentService::MAX_LENGTH],
        ];
    }

    public function body(): string
    {
        return $this->validated('body');
    }
}