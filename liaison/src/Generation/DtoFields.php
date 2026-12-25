<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\Runtime\MappingAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyReadInfo;
use Symfony\Component\PropertyInfo\PropertyWriteInfo;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;

/** @internal The members that Symfony's ObjectNormalizer reads and writes, including getters and setters. */
final readonly class DtoFields
{
    private const ACCESSORS = ['enable_getter_setter_extraction' => true];

    public function __construct(
        private ClassMetadataFactoryInterface $metadata,
        private ReflectionExtractor $extractor = new ReflectionExtractor(),
    ) {}

    /** @param ReflectionClass<object> $class */
    public function problem(ReflectionClass $class, string $name, bool $input): ?string
    {
        $field = $this->metadata->getMetadataFor($class->name)->getAttributesMetadata()[$name] ?? null;
        if ($field === null) {
            return null;
        }
        if ($field->getSerializedPath() !== null) {
            return 'SerializedPath is not supported. Use a nested DTO instead.';
        }

        return MappingAttribute::contextProblem(
            $input ? $field->getDenormalizationContextForGroups([]) : $field->getNormalizationContextForGroups([]),
        );
    }

    /**
     * @param ReflectionClass<object> $class
     * @return iterable<string, ReflectionMethod|ReflectionProperty>
     */
    public function output(ReflectionClass $class): iterable
    {
        foreach ($this->names($class) as $name) {
            $read = $this->extractor->getReadInfo($class->name, $name, self::ACCESSORS);
            if ($read === null || $read->isStatic() || $read->getVisibility() !== PropertyReadInfo::VISIBILITY_PUBLIC) {
                continue;
            }
            yield $name => $read->getType() === PropertyReadInfo::TYPE_METHOD
                ? $class->getMethod($read->getName())
                : $class->getProperty($name);
        }
    }

    /**
     * @param ReflectionClass<object> $class
     * @return iterable<string, ReflectionParameter|ReflectionProperty>
     */
    public function input(ReflectionClass $class): iterable
    {
        $constructor = [];
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $constructor[$parameter->name] = $parameter;
        }
        foreach ($this->names($class, array_keys($constructor)) as $name) {
            $property = $class->hasProperty($name) ? $class->getProperty($name) : null;
            if (isset($constructor[$name])) {
                // A promoted property can also carry its own @var annotation.
                yield $name => $property?->isPromoted() ? $property : $constructor[$name];
                continue;
            }
            $write = $this->extractor->getWriteInfo($class->name, $name, ['enable_constructor_extraction' => false]);
            if ($write?->getType() === PropertyWriteInfo::TYPE_METHOD) {
                yield $name => $class->getMethod($write->getName())->getParameters()[0];
            } elseif ($property?->isPublic() && !$property->isStatic() && !$property->isReadOnly()) {
                yield $name => $property;
            }
        }
    }

    /** @param ReflectionClass<object> $class */
    public static function isOptional(ReflectionClass $class, string $name): bool
    {
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->name === $name) {
                // Symfony passes null for a missing nullable argument.
                return $parameter->isDefaultValueAvailable() || $parameter->allowsNull();
            }
        }

        return $class->hasProperty($name) && $class->getProperty($name)->hasDefaultValue();
    }

    /**
     * @param ReflectionClass<object> $class
     * @param list<string> $arguments
     * @return list<string>
     */
    private function names(ReflectionClass $class, array $arguments = []): array
    {
        $names = [...$arguments, ...array_column($class->getProperties(), 'name')];
        foreach ($this->extractor->getProperties($class->name) ?? [] as $name) {
            // The serializer writes getURL() as "uRL" unless the class declares $URL.
            $names[] = $class->hasProperty($name) ? $name : lcfirst($name);
        }
        $metadata = $this->metadata->getMetadataFor($class->name)->getAttributesMetadata();

        return array_values(array_filter(
            array_unique($names),
            static fn(string $name): bool => !($metadata[$name] ?? null)?->isIgnored(),
        ));
    }
}
