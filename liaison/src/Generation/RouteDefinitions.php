<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\UX\Router\RouteNormalizer;

/** @internal Convert Symfony routes to the public @symfony/ux-router wire format. */
final class RouteDefinitions
{
    /** @return array{tokens: list<array<int, mixed>>, defaults: object, hostTokens: list<array<int, mixed>>, schemes: list<string>} */
    public function normalize(Route $route): array
    {
        if (class_exists(RouteNormalizer::class)) {
            return (new RouteNormalizer())->normalize($route);
        }

        // UX Router's PHP bundle requires PHP 8.4. Keep route matching and PCRE validation
        // on the server when unavailable. Never serialize arbitrary controller defaults.
        $compiled = $route->compile();
        /** @var list<string> $variables */
        $variables = $compiled->getVariables();
        $keys = [...$variables, '_locale', '_canonical_route', '_fragment'];
        if ($route->hasDefault('_query') && self::supportsQueryDefault()) {
            $keys[] = '_query';
        }
        /** @var list<array<int, mixed>> $tokens */
        $tokens = $compiled->getTokens();
        /** @var list<array<int, mixed>> $hostTokens */
        $hostTokens = $compiled->getHostTokens();
        return [
            'tokens' => self::tokens($tokens),
            'hostTokens' => self::tokens($hostTokens),
            'defaults' => (object) array_intersect_key($route->getDefaults(), array_flip($keys)),
            'schemes' => array_values($route->getSchemes()),
        ];
    }

    // Symfony 7.4 accepts a _query parameter but ignores the route default.
    private static function supportsQueryDefault(): bool
    {
        $routes = new RouteCollection();
        $routes->add('test', new Route('/', ['_query' => ['a' => 1]]));
        return (new UrlGenerator($routes, new RequestContext()))->generate('test') === '/?a=1';
    }

    /**
     * @param array<array<int, mixed>> $tokens
     * @return list<array<int, mixed>>
     */
    private static function tokens(array $tokens): array
    {
        foreach ($tokens as $index => $token) {
            if ($token[0] === 'variable') {
                $tokens[$index][2] = null;
            }
        }
        return array_values($tokens);
    }
}
