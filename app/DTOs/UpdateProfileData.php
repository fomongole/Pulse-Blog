<?php

namespace App\DTOs;

final readonly class UpdateProfileData
{
    public function __construct(
        public string $username,
        public ?string $bio,
    ) {}
}