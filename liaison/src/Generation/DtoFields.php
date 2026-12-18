<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use BackedEnum;
use LogicException;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/** @internal Serializer field names and input defaults of a concrete DTO. */
final class DtoFields
{
    /** @param ReflectionClass<object> $class */
    public static function render(
        ReflectionClass $class,
        TypeScript $types,
        TypeModule $module,
        bool $input,
        NameConverterInterface $names,
    ): string {
        $name = $class->name;
        if (is_subclass_of($name, BackedEnum::class)) {
            $values = array_map(static fn(BackedEnum $case): string => json_encode(
                $case->value,
                JSON_THROW_ON_ERROR,
            ), $name::cases());
            return $values ? implode(' | ', $values) : 'never';
        }

        if ($class->isEnum()) {
            throw new LogicException("$name needs string or integer values. Use a backed enum.");
        }

        $defaults = $class->getDefaultProperties();
        foreach ($class->getConstructor()?->getParameters() ?? [] as $param) {
            if ($param->isDefaultValueAvailable()) {
                $defaults[$param->name] = true;
            }
        }

        $fields = [];
        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || $property->getAttributes(Ignore::class) !== []) {
                continue;
            }

            $wire = $names->normalize($property->name, $name, 'json');
            if ($input && $wire === '_form') {
                throw new LogicException("$name reserves _form for validation errors. Rename that field.");
            }

            $optional = $input && array_key_exists($property->name, $defaults);
            if (array_key_exists($wire, $fields)) {
                throw new LogicException("$name has multiple properties serialized as '$wire'.");
            }
            $fields[$wire] = TypeModule::field($wire, $types->reflected($property, $module, $input), $optional);
        }

        if (!$fields) {
            throw new LogicException("$name has no serializable public fields. Use an explicit DTO.");
        }
        return '{ ' . implode('; ', $fields) . ' }';
    }
}
