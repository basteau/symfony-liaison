<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use BackedEnum;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionParameter;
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
        if ($get !== ($map instanceof MapQueryParameter || $map instanceof MapQueryString)) {
            return 'Map queries on GET and payloads or uploads on writes.';
        }
        $resolver = $map instanceof MapQueryParameter
            ? QueryParameterValueResolver::class
            : RequestPayloadValueResolver::class;
        if ($map->resolver !== $resolver) {
            return 'Custom input resolvers have no inferred wire type. Use the default Symfony resolver.';
        }
        if ($map instanceof MapQueryParameter) {
            if (!self::supportsQuery($map, $parameter)) {
                return 'MapQueryParameter requires a scalar or backed enum without custom filters.';
            }
        } elseif (
            !$map instanceof MapUploadedFile
            && ($problem = self::contextProblem($map->serializationContext)) !== null
        ) {
            return $problem;
        }
        $key = match (true) {
            $map instanceof MapQueryString => $map->key,
            $map instanceof MapRequestPayload => null,
            default => $map->name,
        };
        // PHP rewrites spaces and dots, and interprets brackets as array syntax.
        if ($key !== null && ($key === '' || is_numeric($key) || strpbrk($key, " .[]\0") !== false)) {
            return 'Use a valid input field name.';
        }

        return $map;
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
