<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use ReflectionFunctionAbstract;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** @internal Declared return types select the generated helper. The runtime never reads them. */
enum RouteKind
{
    case Page;
    case Redirect;
    case Download;
    case Json;

    public static function classify(string $method, ?string $format, ReflectionFunctionAbstract $controller): ?self
    {
        $type = $controller->getReturnType();
        if ($format === 'json') {
            // A Response hides the shape of its JSON.
            return $type === null || self::includes($type, Response::class) ? null : self::Json;
        }

        if (in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            if (self::includes($type, BinaryFileResponse::class) || self::includes($type, StreamedResponse::class)) {
                return self::Download;
            }
            return self::includes($type, Response::class) && !self::includes($type, JsonResponse::class)
                ? self::Page
                : null;
        }

        return self::includes($type, RedirectResponse::class) ? self::Redirect : null;
    }

    /** @param class-string $class */
    private static function includes(?ReflectionType $type, string $class): bool
    {
        foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $part) {
            if ($part instanceof ReflectionNamedType && is_a($part->getName(), $class, true)) {
                return true;
            }
        }

        return false;
    }
}
