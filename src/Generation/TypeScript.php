<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use BackedEnum;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/** @internal Public DTOs and wire types used by the selected endpoints. */
final class TypeScript
{
    /** @var array<string, string> */
    private array $declarations = [];

    /** @var array<string, string> */
    private array $owners = [];

    public function __construct(
        private readonly Source $source,
    ) {}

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

    public function render(): string
    {
        ksort($this->declarations);
        $output = '';
        foreach ($this->declarations as $name => $type) {
            $output .= "export type $name = $type\n";
        }

        return $output ?: "export {}\n";
    }

    /** @return array<string, string> */
    public function modules(): array
    {
        $files = [];
        foreach ($this->declarations as $alias => $declaration) {
            $class = $this->owners[$alias];
            $path = str_replace('\\', '/', $class) . '.ts';
            $short = new ReflectionClass($class)->getShortName();
            $export = $short . (str_starts_with($alias, $short . 'Input') ? 'Input' : '');
            $imports = [];
            foreach ($this->owners as $reference => $owner) {
                if (!preg_match('/\\b' . preg_quote($reference, '/') . '\\b/', $declaration)) {
                    continue;
                }
                $ownerShort = new ReflectionClass($owner)->getShortName();
                $ownerExport = $ownerShort . (str_starts_with($reference, $ownerShort . 'Input') ? 'Input' : '');
                if ($owner === $class) {
                    $declaration = preg_replace(
                        '/\\b' . preg_quote($reference, '/') . '\\b/',
                        $ownerExport,
                        $declaration,
                    );
                } else {
                    $relative = self::relative($path, str_replace('\\', '/', $owner));
                    $imports[] = "import type { $ownerExport as $reference } from '$relative'";
                }
            }
            $files[$path] = ($files[$path] ?? '') . implode("\n", $imports) . "\nexport type $export = $declaration\n";
        }
        // Input and output in the same file may share imports.
        foreach ($files as $path => $source) {
            $files[$path] = implode("\n", array_unique(explode("\n", $source))) . "\n";
        }
        ksort($files);
        return $files;
    }

    public function import(string $alias, string $from): string
    {
        $class = $this->owners[$alias];
        $short = new ReflectionClass($class)->getShortName();
        $export = $short . (str_starts_with($alias, $short . 'Input') ? 'Input' : '');
        $path = self::relative($from, str_replace('\\', '/', $class));
        return "import type { $export as $alias } from '$path'";
    }

    public static function relative(string $from, string $to): string
    {
        $base = explode('/', dirname($from));
        $target = explode('/', $to);
        while ($base && $target && $base[0] === $target[0]) {
            array_shift($base);
            array_shift($target);
        }
        return ($base ? str_repeat('../', count($base)) : './') . implode('/', $target);
    }

    public function reflected(ReflectionMethod|ReflectionProperty $member, bool $input = false): string
    {
        $type = $member instanceof ReflectionMethod ? $member->getReturnType() : $member->getType();
        if (!$type instanceof ReflectionNamedType) {
            throw new LogicException("Give {$member->class}::{$member->name} a concrete PHP type.");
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

    private function listType(ReflectionMethod|ReflectionProperty $member, bool $input): string
    {
        $class = $member->getDeclaringClass();
        $doc = (string) $member->getDocComment();
        $tag = $member instanceof ReflectionMethod ? 'return' : 'var';
        $pattern = 'list<\s*([\w\\\\]+)\s*>';
        if (!preg_match("~@$tag\\s+$pattern~", $doc, $match)) {
            $ctor = (string) $class->getConstructor()?->getDocComment();
            $param = '~@param\s+' . $pattern . '\s+\$' . $member->name . '\b~';
            if (!$member instanceof ReflectionProperty || !preg_match($param, $ctor, $match)) {
                throw new LogicException(
                    "Annotate {$member->class}::{$member->name} with /** @$tag list<Item> */ so Liaison knows the array element type.",
                );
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
        if ($input && !$class->isEnum()) {
            $alias .= 'Input';
        }
        if (($this->owners[$alias] ?? null) === $name) {
            return $alias;
        }
        if (isset($this->owners[$alias])) {
            $alias .= '_' . substr(hash('sha256', $name), 0, 8);
            if (isset($this->owners[$alias])) {
                return $alias;
            }
        }
        // Reserve the name before descending into nested DTOs.
        $this->owners[$alias] = $name;

        if (is_subclass_of($name, BackedEnum::class)) {
            $values = array_map(static fn(BackedEnum $case): string => json_encode(
                $case->value,
                JSON_THROW_ON_ERROR,
            ), $name::cases());
            $this->declarations[$alias] = implode(' | ', $values) ?: 'never';

            return $alias;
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
        $this->declarations[$alias] = '{ ' . implode('; ', $fields) . ' }';

        return $alias;
    }
}
