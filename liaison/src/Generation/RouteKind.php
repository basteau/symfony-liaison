<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use ReflectionFunctionAbstract;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** @internal Declared return types select the generated helper. The runtime never reads them. */
enum RouteKind
{
    case Page;
    case Action;
    case Json;

    public static function classify(string $method, ?string $format, ReflectionFunctionAbstract $controller): ?self
    {
        $type = $controller->getReturnType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $class = $type->getName();
        if ($format === 'json') {
            return is_a($class, Response::class, true) ? null : self::Json;
        }

        if (in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return is_a($class, Response::class, true) ? self::Page : null;
        }

        return is_a($class, RedirectResponse::class, true) ? self::Action : null;
    }
}
