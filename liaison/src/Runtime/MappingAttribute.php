<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use BackedEnum;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\QueryParameterValueResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\RequestPayloadValueResolver;

/** @internal Recognize only mappings whose wire type follows from the declaration. */
final class MappingAttribute
{
    public static function forParameter(
        ReflectionParameter $parameter,
        bool $get,
    ): MapQueryParameter|MapQueryString|MapRequestPayload|MapUploadedFile|string|null {
        $attributes = [
            ...$parameter->getAttributes(MapQueryParameter::class),
            ...$parameter->getAttributes(MapQueryString::class, ReflectionAttribute::IS_INSTANCEOF),
            ...$parameter->getAttributes(MapRequestPayload::class, ReflectionAttribute::IS_INSTANCEOF),
            ...$parameter->getAttributes(MapUploadedFile::class, ReflectionAttribute::IS_INSTANCEOF),
        ];
        if (!$attributes) {
            return null;
        }
        if (count($attributes) !== 1) {
            return 'Use only one mapping attribute.';
        }
        $map = $attributes[0]->newInstance();
        $resolver = $map instanceof MapQueryParameter
            ? QueryParameterValueResolver::class
            : RequestPayloadValueResolver::class;
        if ($map->resolver !== $resolver) {
            return 'Custom input resolvers have no inferred wire type. Use the default Symfony resolver.';
        }
        $problem = match (true) {
            $map instanceof MapQueryParameter => self::supportsQuery($map, $parameter)
                ? null
                : 'MapQueryParameter requires a scalar or backed enum without custom filters.',
            $get !== $map instanceof MapQueryString
                => 'Use MapQueryString only on GET, and payloads or uploads only on writes.',
            $map instanceof MapUploadedFile => self::multiple($parameter) === null
                ? 'Use UploadedFile, an array of files or variadic UploadedFile arguments.'
                : null,
            default => self::contextProblem($map->serializationContext),
        };
        $key = match (true) {
            $map instanceof MapQueryString => $map->key,
            $map instanceof MapRequestPayload => null,
            default => $map->name ?? $parameter->name,
        };
        return $problem ?? self::fieldProblem($key) ?? $map;
    }

    /** Null means Symfony cannot pass the uploaded value to this parameter. */
    public static function multiple(ReflectionParameter $parameter): ?bool
    {
        $type = $parameter->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : '';
        return match (true) {
            $name === 'array' && !$parameter->isVariadic() => true,
            class_exists($name) && is_a(UploadedFile::class, $name, true) => $parameter->isVariadic(),
            default => null,
        };
    }

    public static function optional(ReflectionParameter $parameter): bool
    {
        return $parameter->allowsNull() || $parameter->isDefaultValueAvailable();
    }

    public static function fieldProblem(?string $key): ?string
    {
        if (in_array($key, ['_payload', '_form'], true)) {
            return 'Rename the reserved input field.';
        }
        // PHP rewrites spaces and dots, and interprets brackets as array syntax.
        if ($key !== null && ($key === '' || is_numeric($key) || strpbrk($key, " .[]\0") !== false)) {
            return 'Use a valid input field name.';
        }

        return null;
    }

    public static function contextProblem(array $context): ?string
    {
        foreach ([
            'groups',
            'ignored_groups',
            'attributes',
            'ignored_attributes',
            'callbacks',
            'default_constructor_arguments',
            'require_all_properties',
            'skip_null_values',
            'enable_max_depth',
        ] as $option) {
            $value = $context[$option] ?? null;
            if ($option === 'attributes' ? $value !== null : (bool) $value) {
                return "Serializer context '$option' can change the wire shape. Use a dedicated DTO instead.";
            }
        }

        return null;
    }

    private static function supportsQuery(MapQueryParameter $map, ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        return (
            $map->filter === null
            && !$map->flags
            && !$map->options
            && !$parameter->isVariadic()
            && $type instanceof ReflectionNamedType
            && (
                in_array($type->getName(), ['string', 'int', 'float', 'bool'], true)
                || is_subclass_of($type->getName(), BackedEnum::class)
            )
        );
    }
}
