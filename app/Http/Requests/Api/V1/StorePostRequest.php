<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\CreatePostData;
use App\Http\Requests\Concerns\HasPostImages;
use App\Services\PostService;
use Illuminate\Foundation\Http\FormRequest;

final class StorePostRequest extends FormRequest
{
    use HasPostImages;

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
            'body' => ['nullable', 'string', 'max:2000', 'required_without:images'],
            'images' => ['nullable', 'array', 'max:'.PostService::MAX_IMAGES, 'required_without:body'],
            ...$this->imageRules(),
        ];
    }

    public function toData(): CreatePostData
    {
        return new CreatePostData(
            body: $this->validated('body'),
            images: $this->newImages(),
        );
    }
}