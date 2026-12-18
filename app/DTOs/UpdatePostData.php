<?php

namespace App\DTOs;

final readonly class UpdatePostData
{
    public function __construct(
        public ?string $body,
    ) {}
}