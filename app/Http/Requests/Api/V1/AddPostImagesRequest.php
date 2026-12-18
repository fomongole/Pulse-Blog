<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\HasPostImages;
use App\Services\PostService;
use Illuminate\Foundation\Http\FormRequest;

final class AddPostImagesRequest extends FormRequest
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
            'images' => ['required', 'array', 'min:1', 'max:'.PostService::MAX_IMAGES],
            ...$this->imageRules(),
        ];
    }

    /**
     * @return list<\App\DTOs\NewPostImage>
     */
    public function toImages(): array
    {
        return $this->newImages();
    }
}