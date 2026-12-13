<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class SearchResults
{
    /** @param list<ProjectView> $items */
    public function __construct(public array $items) {}
}
