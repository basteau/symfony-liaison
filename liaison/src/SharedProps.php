<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Symfony\Component\HttpFoundation\Request;

interface SharedProps
{
    /** @return array<string, mixed> Public page props. Return closures for expensive values. */
    public function share(Request $request): array;
}
