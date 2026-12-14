<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation\Billing;

final readonly class View
{
    public function __construct(
        public int $amount,
    ) {}
}
