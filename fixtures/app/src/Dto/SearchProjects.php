<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SearchProjects
{
    public function __construct(
        #[Assert\Length(min: 2, max: 80, minMessage: 'Enter a longer search term.')]
        public string $q = '',
    ) {}
}
