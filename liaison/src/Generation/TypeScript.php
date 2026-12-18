<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/** @internal Public DTOs and wire types used by the selected endpoints. */
final class TypeScript
{
    /** @var array<string, array<string, string>> */
    private array $declarations = [];

    /** @var array<string, TypeModule> */
    private array $modules = [];

    public function __construct(
        private readonly Source $source,
        private readonly NameConverterInterface $names,
    ) {}

    /** @return array<string, string> */
    public function modules(): array
    {
        $files = [];
        foreach ($this->declarations as $path => $declarations) {
            ksort($declarations);
            $files[$path] = $this->modules[$path]->imports();
            foreach ($declarations as $export => $type) {
                $files[$path] .= "export type $export = $type\n";
            }
        }
        ksort($files);
        return $files;
    }

    public function reflected(
        ReflectionMethod|ReflectionProperty $member,
        TypeModule $module,
        bool $input = false,
    ): string {
        $type = $member instanceof ReflectionMethod ? $member->getReturnType() : $member->getType();
        if (!$type instanceof ReflectionNamedType) {
            throw new LogicException("Give {$member->class}::{$member->name} a concrete PHP type.");
        }

        $name = $type->getName();
        if ($name === 'self') {
            $name = $member->class;
        }
        $ts =
            $member instanceof ReflectionProperty && $name === 'array'
                ? $this->named($this->source->listItem($member), $module, $input) . '[]'
                : $this->named($name, $module, $input);

        return $ts . ($type->allowsNull() ? ' | null' : '');
    }

    public function named(string $name, ?TypeModule $module = null, bool $input = false): string
    {
        $primitives = [
            'string' => 'string',
            'int' => 'number',
            'float' => 'number',
            'bool' => 'boolean',
            'true' => 'true',
            'false' => 'false',
            'null' => 'null',
        ];
        return $primitives[$name] ?? $this->dto($name, $module, $input);
    }

    private function dto(string $name, ?TypeModule $from, bool $input): string
    {
        if (!class_exists($name)) {
            throw new LogicException("Unsupported type '$name'. Use a concrete DTO.");
        }

        $class = new ReflectionClass($name);
        $short = $class->getShortName();
        $path = str_replace('\\', '/', $class->name) . '.ts';
        $export = $short . ($input && !$class->isEnum() ? 'Input' : '');
        TypeModule::checkExport($export, $class->name);
        $alias = $from?->reference($path, $export) ?? $export;
        if (isset($this->declarations[$path][$export])) {
            return $alias;
        }
        // Reserve both the module and its export before following recursive references.
        $module = $this->modules[$path] ??= new TypeModule($path, $short);
        $this->declarations[$path][$export] = '';

        $this->declarations[$path][$export] = DtoFields::render($class, $this, $module, $input, $this->names);
        return $alias;
    }
}
