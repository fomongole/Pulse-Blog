<?php

namespace App\DTOs;

final readonly class CreateCommentData
{
    public function __construct(
        public string $body,
        public ?int $replyToCommentId = null,
    ) {}
}