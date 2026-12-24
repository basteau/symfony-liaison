<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Closure;
use DateInterval;
use DateTimeInterface;
use DateTimeZone;
use phpDocumentor\Reflection\Types\ContextFactory;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use ReflectionClass;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ArrayShapeType;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\UnionType;

/** @internal Translate one PHP type to the TypeScript type of its JSON value. */
final readonly class WireType
{
    private const BUILTIN = [
        'string' => 'string',
        'int' => 'number',
        'float' => 'number',
        'bool' => 'boolean',
        'true' => 'true',
        'false' => 'false',
        'null' => 'null',
        // Liaison answers a void action with an empty response.
        'void' => 'null',
    ];

    /** Symfony's serializer reads and writes these classes as strings. */
    private const STRINGS = [
        DateTimeInterface::class,
        DateTimeZone::class,
        DateInterval::class,
        'Symfony\Component\Uid\AbstractUid',
    ];

    /** @param Closure(string): string $report Record a problem and return a placeholder type. */
    public function __construct(
        private TypeScript $types,
        private TypeModule $module,
        private bool $input,
        private Closure $report,
    ) {}

    public function of(Type $type): string
    {
        if ($type instanceof UnionType) {
            $parts = [];
            foreach ($type->getTypes() as $part) {
                $parts[] = $this->of($part);
            }
            $parts = array_unique($parts);
            // Keep null last, as in Symfony's own "?string".
            usort($parts, static fn(string $a, string $b): int => ($a === 'null') <=> ($b === 'null'));

            return implode(' | ', $parts);
        }
        if ($type instanceof ArrayShapeType) {
            return $this->shape($type);
        }
        if ($type instanceof CollectionType) {
            return $this->collection($type);
        }
        if ($type instanceof ObjectType) {
            return $this->object($type->getClassName());
        }

        $builtin = $type instanceof BuiltinType ? self::BUILTIN[$type->getTypeIdentifier()->value] ?? null : null;

        return $builtin ?? ($this->report)("uses '$type', which has no TypeScript equivalent. Use a DTO.");
    }

    public function object(string $class): string
    {
        foreach (self::STRINGS as $string) {
            if (is_a($class, $string, true)) {
                return 'string';
            }
        }
        if (class_exists($class)) {
            $reflection = new ReflectionClass($class);
            if (!$reflection->isInternal() && !$reflection->isAbstract()) {
                return $this->types->dto($class, $this->module, $this->input);
            }
        }
        return ($this->report)("uses '$class', which has no TypeScript equivalent. Use a concrete DTO.");
    }

    private function shape(ArrayShapeType $type): string
    {
        $fields = [];
        $isTuple = array_is_list($type->getShape());
        foreach ($type->getShape() as $name => $field) {
            $value = $this->of($field['type']);
            $fields[] = $isTuple
                ? ($field['optional'] ? "($value)?" : $value)
                : TypeModule::field((string) $name, $value, $field['optional']);
        }

        return $isTuple ? '[' . implode(', ', $fields) . ']' : '{ ' . implode('; ', $fields) . ' }';
    }

    private function collection(CollectionType $type): string
    {
        $wrapped = $type->getWrappedType();
        $container = $wrapped instanceof GenericType ? $wrapped->getWrappedType() : $wrapped;
        if (!$container instanceof BuiltinType) {
            return ($this->report)("uses '$type'. Use a PHP array with list<Item> instead.");
        }

        $value = $type->getCollectionValueType();
        $isMap = (string) $type->getCollectionKeyType() === 'string';
        if (!$type->isList() && !$isMap && (string) $value === 'mixed') {
            return ($this->report)(
                class_exists(PhpDocParser::class)
                    ? 'needs an array type. Annotate it with list<Item>, Item[] or array<string, Item>.'
                    : 'needs PHPDoc support for its array type. Run composer require symfony/serializer-pack.',
            );
        }
        // FrameworkBundle only lets the serializer create the items when both packages are installed.
        if ($this->input && !$value instanceof BuiltinType && !class_exists(ContextFactory::class)) {
            return ($this->report)(
                'would reach the controller as plain arrays. Run composer require symfony/serializer-pack.',
            );
        }

        $item = $this->of($value);
        if ($isMap) {
            return "Record<string, $item>";
        }

        return ($value instanceof UnionType ? "($item)" : $item) . '[]';
    }
}
