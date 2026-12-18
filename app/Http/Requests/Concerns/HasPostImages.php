<?php

namespace App\Http\Requests\Concerns;

use App\DTOs\NewPostImage;

trait HasPostImages
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function imageRules(): array
    {
        return [
            'images.*' => ['array'],
            'images.*.file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'], // 5 MB
            'images.*.caption' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return list<NewPostImage>
     */
    protected function newImages(): array
    {
        return array_map(
            fn (array $image) => new NewPostImage($image['file'], $image['caption'] ?? null),
            array_values($this->validated('images', [])),
        );
    }
}