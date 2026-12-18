<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\CreateCommentData;
use App\Services\CommentService;
use Illuminate\Foundation\Http\FormRequest;

final class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Existence and "same post" of the reply target are business rules, checked in the service.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.CommentService::MAX_LENGTH],
            'reply_to_comment_id' => ['nullable', 'integer'],
        ];
    }

    public function toData(): CreateCommentData
    {
        $replyTo = $this->validated('reply_to_comment_id');

        return new CreateCommentData(
            body: $this->validated('body'),
            replyToCommentId: $replyTo === null ? null : (int) $replyTo,
        );
    }
}