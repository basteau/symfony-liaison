<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\PropertyAccess\PropertyPath;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** @internal */
final class ValidationErrors
{
    /** @return array<string, string> */
    public static function messages(
        ValidationFailedException $failure,
        ?NameConverterInterface $names,
        ?string $key = null,
        ?MappedInput $input = null,
    ): array {
        $messages = [];
        $type = $input?->type();
        foreach ($failure->getViolations() as $violation) {
            $path = $violation->getPropertyPath();
            $file = false;
            foreach ($input?->files ?? [] as $name => $parameter) {
                if ($path === $parameter->name || str_starts_with($path, $parameter->name . '[')) {
                    $path = $name . substr($path, strlen($parameter->name));
                    $file = true;
                    break;
                }
            }
            $field = self::field($path, $failure->getValue(), $names, $file ? null : $type);
            if ($key !== null && $field !== '_form') {
                $field = $key . '.' . $field;
            }
            $messages[$field] ??= (string) $violation->getMessage();
        }

        return $messages;
    }

    private static function field(string $path, mixed $value, ?NameConverterInterface $names, ?Type $type): string
    {
        if ($path === '') {
            return '_form';
        }

        // Walk values when available, and declared types when deserialization left holes.
        // Never invoke application getters just to report a validation failure.
        $segments = [];
        $reflection = new ReflectionExtractor();
        $docs = new PhpDocExtractor();
        $propertyPath = new PropertyPath($path);
        foreach ($propertyPath->getElements() as $segment) {
            if ($type instanceof NullableType) {
                $type = $type->getWrappedType();
            }
            $class = match (true) {
                $value instanceof File => null,
                is_object($value) => $value::class,
                $type instanceof ObjectType => $type->getClassName(),
                default => null,
            };
            $values = is_object($value) ? get_object_vars($value) : (array) $value;
            // The path of an upload starts with its form field.
            if ($class !== null) {
                // Serializer type errors can already use the wire name. Resolve it back
                // before descending, rather than normalizing the same name twice.
                $property = property_exists($class, $segment)
                    ? $segment
                    : $names?->denormalize($segment, $class, 'json') ?? $segment;
                $segments[] = $names?->normalize($property, $class, 'json') ?? $property;
                $type = $docs->getType($class, $property) ?? $reflection->getType($class, $property);
                $value = $values[$property] ?? null;
            } else {
                $segments[] = $segment;
                $type = $type instanceof CollectionType ? $type->getCollectionValueType() : null;
                $value = $values[$segment] ?? null;
            }
        }

        return implode('.', $segments);
    }
}
