<?php

declare(strict_types=1);

namespace App\Dto\Frontend;

final readonly class ActivityList
{
    /** @param list<string> $items */
    public function __construct(
        public array $items,
    ) {}
}
