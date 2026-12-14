<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class Preferences
{
    public function __construct(
        public bool $compact,
    ) {}
}
