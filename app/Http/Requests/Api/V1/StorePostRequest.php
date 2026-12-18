<?php

namespace App\Http\Requests\Api\V1;

use App\DTOs\CreatePostData;
use App\DTOs\NewPostImage;
use App\Services\PostService;
use Illuminate\Foundation\Http\FormRequest;

final class StorePostRequest extends FormRequest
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
            'body' => ['nullable', 'string', 'max:2000', 'required_without:images'],
            'images' => ['nullable', 'array', 'max:'.PostService::MAX_IMAGES, 'required_without:body'],
            'images.*' => ['array'],
            'images.*.file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'], // 5 MB
            'images.*.caption' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toData(): CreatePostData
    {
        $images = array_map(
            fn (array $image) => new NewPostImage($image['file'], $image['caption'] ?? null),
            array_values($this->validated('images', [])),
        );

        return new CreatePostData(
            body: $this->validated('body'),
            images: $images,
        );
    }
}