<?php

namespace App\DTOs;

use App\Support\Phone;
use InvalidArgumentException;

final readonly class RegisterData
{
    public function __construct(
        public string $name,
        public ?string $email,
        public ?string $phone,
        public string $password,
    ) {
        if ($email === null && $phone === null) {
            throw new InvalidArgumentException('An email or a phone number is required.');
        }
    }

    /**
     * @param  array{name: string, email?: ?string, phone?: ?string, password: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: trim($data['name']),
            email: filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null,
            phone: filled($data['phone'] ?? null) ? Phone::normalize($data['phone']) : null,
            password: $data['password'],
        );
    }
}