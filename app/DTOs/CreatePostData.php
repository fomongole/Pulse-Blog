<?php

namespace App\DTOs;

final readonly class CreatePostData
{
    /**
     * @param  list<NewPostImage>  $images
     */
    public function __construct(
        public ?string $body,
        public array $images = [],
    ) {}
}