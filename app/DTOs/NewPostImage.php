<?php

namespace App\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class NewPostImage
{
    public function __construct(
        public UploadedFile $file,
        public ?string $caption = null,
    ) {}
}