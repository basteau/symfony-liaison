<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Symfony\Component\Routing\Route;
use Symfony\UX\Router\RouteNormalizer;

/** @internal The only dependency on UX Router's internal normalization API. */
final class RouteDefinitions
{
    /** @return array{tokens: list<array<int, mixed>>, defaults: object, hostTokens: list<array<int, mixed>>, schemes: list<string>} */
    public function normalize(Route $route): array
    {
        return new RouteNormalizer()->normalize($route);
    }
}
