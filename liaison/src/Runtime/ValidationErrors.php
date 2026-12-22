<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\PropertyAccess\PropertyPath;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** @internal */
final class ValidationErrors
{
    /** @return array<string, string> */
    public static function messages(
        ValidationFailedException $failure,
        ?NameConverterInterface $names,
        ?string $key = null,
    ): array {
        $messages = [];
        foreach ($failure->getViolations() as $violation) {
            $field = self::field($violation->getPropertyPath(), $failure->getValue(), $names);
            if ($key !== null && $field !== '_form') {
                $field = $key . '.' . $field;
            }
            $messages[$field] ??= (string) $violation->getMessage();
        }

        return $messages;
    }

    private static function field(string $path, mixed $value, ?NameConverterInterface $names): string
    {
        if ($path === '') {
            return '_form';
        }

        // Walk only public DTO fields. Keep list offsets as separate dot segments.
        $segments = [];
        foreach ((new PropertyPath($path))->getElements() as $segment) {
            // The path of an upload starts with its form field.
            if (is_object($value) && !$value instanceof File) {
                $segments[] = $names instanceof MetadataAwareNameConverter
                    ? $names->normalize($segment, $value::class, 'json')
                    : $names?->normalize($segment) ?? $segment;
                $value = get_object_vars($value)[$segment] ?? null;
            } else {
                $segments[] = $segment;
                $value = is_array($value) ? $value[$segment] ?? null : null;
            }
        }

        return implode('.', $segments);
    }
}
