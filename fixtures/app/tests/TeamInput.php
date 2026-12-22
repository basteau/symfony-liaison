<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\RenameProject;

final readonly class TeamInput
{
    /**
     * @param list<RenameProject> $members
     * @param array<string, RenameProject> $roles
     */
    public function __construct(
        public array $members,
        public array $roles,
        public ?\DateTimeImmutable $due,
    ) {}
}
