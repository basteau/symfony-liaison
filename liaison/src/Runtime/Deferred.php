<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Closure;

/**
 * @internal
 * @template T
 */
final readonly class Deferred
{
    /** @param Closure(): T $provider */
    public function __construct(
        public Closure $provider,
        public string $group,
    ) {}
}
