<?php

namespace Tohawk89\SsoClient\TokenHandoff;

use DateTimeInterface;

class IssuedToken
{
    public function __construct(
        public string $plainTextToken,
        public string $id,
        public ?DateTimeInterface $expiresAt = null,
    ) {}
}
