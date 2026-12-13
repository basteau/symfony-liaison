<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RenameProject
{
    public function __construct(
        #[Assert\NotBlank(message: 'Enter a project name.', normalizer: 'trim')]
        #[Assert\Length(max: 120)]
        public string $name,
    ) {}
}
