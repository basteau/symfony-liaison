<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use BackedEnum;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/** @internal Public wire types reachable from the selected endpoints. */
final class TypeScript
{
    /** @var array<string, string> */
    private array $declarations = [];

    /** @var array<string, string> */
    private array $owners = [];

    /** @var array<class-string, bool> */
    private array $firstUseAsInput = [];

    public function __construct(private readonly Source $source) {}

    public static function identifier(string $value): string
    {
        $parts = preg_split('/[^a-zA-Z0-9]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        $name = implode('', array_map(ucfirst(...), $parts ?: []));
        if ($name === '' || is_numeric($name[0])) {
            throw new LogicException("Invalid TypeScript name for '$value'.");
        }

        return $name;
    }

    public static function field(string $name, string $type, bool $optional = false): string
    {
        $key = preg_match('/^[a-zA-Z_]\w*$/D', $name) ? $name : json_encode($name, JSON_THROW_ON_ERROR);

        return $key . ($optional ? '?: ' : ': ') . $type;
    }

    /** @param list<string> $fields */
    public function declare(string $name, string $owner, array $fields): void
    {
        if (isset($this->owners[$name]) && $this->owners[$name] !== $owner) {
            throw new LogicException("$owner and {$this->owners[$name]} both export $name.");
        }
        $this->owners[$name] = $owner;
        $this->declarations[$name] = $fields === [] ? 'Record<string, never>' : '{ ' . implode('; ', $fields) . ' }';
    }

    public function render(): string
    {
        ksort($this->declarations);
        $output = '';
        foreach ($this->declarations as $name => $type) {
            $output .= "export type $name = $type\n";
        }

        return $output ?: "export {}\n";
    }

    public function reflected(ReflectionMethod|ReflectionProperty|ReflectionParameter $member, bool $input = false): string
    {
        $type = $member instanceof ReflectionMethod ? $member->getReturnType() : $member->getType();
        if (!$type instanceof ReflectionNamedType) {
            throw new LogicException("Give {$member->name} a concrete PHP type.");
        }

        $name = $type->getName();
        $ts = $name === 'array' ? $this->listType($member, $input) : $this->named($name, $input);

        return $ts . ($type->allowsNull() ? ' | null' : '');
    }

    public function named(string $name, bool $input = false): string
    {
        return match ($name) {
            'string' => 'string',
            'int', 'float' => 'number',
            'bool' => 'boolean',
            'true', 'false', 'null' => $name,
            default => $this->dto($name, $input),
        };
    }

    private function listType(ReflectionMethod|ReflectionProperty|ReflectionParameter $member, bool $input): string
    {
        $class = $member->getDeclaringClass();
        $doc = $member instanceof ReflectionParameter ? '' : (string) $member->getDocComment();
        $tag = $member instanceof ReflectionMethod ? 'return' : 'var';
        $pattern = 'list<\s*([\w\\\\]+)\s*>';
        if (!preg_match("~@$tag\\s+$pattern~", $doc, $match)) {
            $ctor = (string) $class?->getConstructor()?->getDocComment();
            $param = '~@param\s+' . $pattern . '\s+\$' . $member->name . '\b~';
            if (!$member instanceof ReflectionProperty || !preg_match($param, $ctor, $match)) {
                throw new LogicException("Annotate {$member->name} with @$tag list<Item>.");
            }
        }

        $item = $match[1];
        if (!in_array($item, ['string', 'int', 'float', 'bool'], true)) {
            $item = $this->source->resolve($class, $item);
        }

        return $this->named($item, $input) . '[]';
    }

    private function dto(string $name, bool $input): string
    {
        if (!class_exists($name)) {
            throw new LogicException("Unsupported type '$name'. Use a concrete DTO.");
        }

        $class = new ReflectionClass($name);
        $alias = $class->getShortName();
        // An omitted request field can still be required on the normalized response.
        $this->firstUseAsInput[$name] ??= $input;
        if (!$class->isEnum() && $this->firstUseAsInput[$name] !== $input) {
            $alias .= $input ? 'Input' : 'Output';
        }
        if (($this->owners[$alias] ?? null) === $name) {
            return $alias;
        }
        $this->declare($alias, $name, []);
        if (is_subclass_of($name, BackedEnum::class)) {
            $values = array_map(
                static fn (BackedEnum $case): string => json_encode($case->value, JSON_THROW_ON_ERROR),
                $name::cases(),
            );
            $this->declarations[$alias] = implode(' | ', $values) ?: 'never';

            return $alias;
        }

        $defaults = $class->getDefaultProperties();
        foreach ($class->getConstructor()?->getParameters() ?? [] as $param) {
            if ($param->isDefaultValueAvailable()) {
                $defaults[$param->name] = true;
            }
        }

        $fields = [];
        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || $property->getAttributes(Ignore::class)) {
                continue;
            }

            $attribute = $property->getAttributes(SerializedName::class)[0] ?? null;
            $wire = $attribute ? array_first($attribute->getArguments()) : $property->name;
            if (!is_string($wire)) {
                throw new LogicException("Give $name::{$property->name} a serialized field name.");
            }
            if ($input && $wire === '_form') {
                throw new LogicException("$name reserves _form for validation errors. Rename that field.");
            }

            $optional = $input && array_key_exists($property->name, $defaults);
            $fields[] = self::field($wire, $this->reflected($property, $input), $optional);
        }

        if (!$fields) {
            throw new LogicException("$name has no serializable public fields. Use an explicit DTO.");
        }
        $this->declare($alias, $name, $fields);

        return $alias;
    }
}
