<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\PropertyAccess\PropertyPath;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Throwable;

/** @internal */
final class ValidationErrors
{
    /** RequestPayloadValueResolver wraps its violations in an HTTP exception. Null means an application exception. */
    public static function failure(Throwable $exception, MappedInput $input): ?ValidationFailedException
    {
        $failure = $exception->getPrevious();

        return $exception instanceof HttpExceptionInterface
        && in_array($exception->getStatusCode(), $input->validationStatuses, true)
        && $failure instanceof ValidationFailedException
            ? $failure
            : null;
    }

    /** @return array<string, non-empty-list<string>> */
    public static function messages(
        ValidationFailedException $failure,
        ?NameConverterInterface $names,
        ?MappedInput $input = null,
    ): array {
        $messages = [];
        $value = $failure->getValue();
        // An upload argument can have the same PHP name as a field on the payload DTO.
        $upload = $value instanceof File || is_array($value) && reset($value) instanceof File;
        $files = $upload ? $input?->files ?? [] : [];
        $type = $upload ? null : $input?->type();
        foreach ($failure->getViolations() as $violation) {
            $path = $violation->getPropertyPath();
            foreach ($files as $name => $parameter) {
                if ($path === $parameter->name || str_starts_with($path, $parameter->name . '[')) {
                    $path = $name . substr($path, strlen($parameter->name));
                    break;
                }
            }
            // A missing file has no File instance. Its path is already the public upload alias.
            $field = $value === null && isset($input->files[$path]) ? $path : self::field($path, $value, $names, $type);
            if ($input?->key !== null && $field !== '_form') {
                $field = $input->key . '.' . $field;
            }
            $messages[$field][] = (string) $violation->getMessage();
        }

        return $messages;
    }

    public static function field(string $path, mixed $value, ?NameConverterInterface $names, ?Type $type): string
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
