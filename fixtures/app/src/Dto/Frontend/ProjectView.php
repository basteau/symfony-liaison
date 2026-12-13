<?php

declare(strict_types=1);

namespace App\Dto\Frontend;

final readonly class ProjectView
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
