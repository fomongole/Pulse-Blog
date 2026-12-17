<?php

namespace App\DTOs;

final readonly class LoginData
{
    public function __construct(
        public string $login,      // an email OR a phone number
        public string $password,
    ) {}
}