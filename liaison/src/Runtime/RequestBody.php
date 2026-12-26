<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;

/** @internal Tell values from HTML controls, which are always strings, from typed JSON. */
final class RequestBody
{
    /** Whether a write can hold uploads or HTML values. */
    public static function applies(Request $request, MappedInput $input): bool
    {
        // Inertia sends a form without a file as JSON. Symfony itself converts the values of other form media types.
        $html = $request->getRequestFormat() !== 'json' && $request->getContentTypeFormat() === 'json';

        return !$request->isMethodSafe() && ($html || $input->files && $request->isMethod('POST'));
    }

    /** The text fields of a multipart body. Null for another media type. */
    public static function fields(Request $request): ?array
    {
        $media = explode(';', (string) $request->headers->get('Content-Type'), limit: 2)[0];

        return strtolower(trim($media)) === 'multipart/form-data' ? $request->request->all() : null;
    }

    /** Whether the values are strings from HTML controls instead of typed JSON. */
    public static function html(Request $request, array $data): bool
    {
        return self::fields($request) !== null || $request->getRequestFormat() !== 'json' && !self::typed($data);
    }

    /** HTML controls only have strings, so a number or boolean means that JavaScript built the payload. */
    public static function typed(array $data): bool
    {
        return array_any($data, static fn(mixed $value): bool => is_array($value)
            ? self::typed($value)
            : is_scalar($value) && !is_string($value));
    }
}
