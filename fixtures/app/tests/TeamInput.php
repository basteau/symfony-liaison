<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\RenameProject;

final readonly class TeamInput
{
    /** @param list<RenameProject> $members */
    public function __construct(
        public array $members,
    ) {}
}
