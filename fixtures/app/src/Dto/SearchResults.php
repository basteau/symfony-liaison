<?php

declare(strict_types=1);

namespace App\Dto;

use App\Dto\Frontend\ProjectView;

final readonly class SearchResults
{
    /** @param list<ProjectView> $items */
    public function __construct(
        public array $items,
    ) {}
}
