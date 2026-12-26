<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use BackedEnum;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\TypeInfo\Exception\ExceptionInterface;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;

/** @internal Public DTOs and wire types used by the selected endpoints. */
final class TypeScript
{
    /** @var list<string> Every type without a TypeScript equivalent, so one run reports them all. */
    public array $problems = [];

    /** @var array<string, array<string, string>> */
    private array $declarations = [];

    /** @var array<string, string> Enum cases as values, by module path. */
    private array $cases = [];

    /** @var array<string, TypeModule> */
    private array $modules = [];

    private readonly TypeResolver $resolver;

    public function __construct(
        private readonly string $projectDir,
        private readonly DtoFields $fields,
        private readonly NameConverterInterface $names,
    ) {
        $this->resolver = TypeResolver::create();
    }

    /** @return array<string, string> */
    public function modules(): array
    {
        $files = [];
        foreach ($this->declarations as $path => $declarations) {
            ksort($declarations);
            $files[$path] = $this->modules[$path]->imports();
            foreach ($declarations as $export => $type) {
                $files[$path] .= "export type $export = $type\n" . ($this->cases[$path] ?? '');
            }
        }
        return $files;
    }

    /** The declared type of a property or parameter, or the return type of a method. */
    public function member(
        ReflectionMethod|ReflectionParameter|ReflectionProperty $member,
        TypeModule $module,
        bool $input = false,
    ): string {
        $report = function (string $problem) use ($member): string {
            $class = $member->getDeclaringClass();
            $file = Path::makeRelative((string) $class?->getFileName(), $this->projectDir);
            $name = $member instanceof ReflectionMethod ? "$member->name()" : "\$$member->name";
            $this->problems[] = "$file: {$class?->name}::$name $problem";

            return 'unknown';
        };

        try {
            $type = $this->resolver->resolve($member);
        } catch (ExceptionInterface) {
            return $report('needs a PHP type or a valid PHPDoc type.');
        }

        return (new WireType($this, $module, $input, $report))->of($type);
    }

    /** @param class-string $name
     * @param list<string> $other
     */
    public function checkInputRoots(string $name, array $other, string $route): void
    {
        if (!$other) {
            return;
        }
        foreach ($this->fields->input(new ReflectionClass($name)) as $field => $member) {
            $wire = $this->names->normalize($field, $name, 'json');
            if (in_array($wire, $other, true)) {
                $this->problems[] = "$route: $name::\$$field conflicts with '$wire'. Use distinct input field names.";
            }
        }
    }

    /** @param class-string $name */
    public function dto(string $name, ?TypeModule $from = null, bool $input = false): string
    {
        $class = new ReflectionClass($name);
        $short = $class->getShortName();
        $path = str_replace('\\', '/', $class->name) . '.ts';
        $export = $short . ($input && !$class->isEnum() ? 'Input' : '');
        TypeModule::checkExport($export, $class->name);
        $alias = $from?->reference($path, $export) ?? $export;
        if (isset($this->declarations[$path][$export])) {
            if ($input && $this->declarations[$path][$export] === '') {
                $this->problems[] = "$name: Recursive input. Use a finite request DTO for validation paths.";
            }
            return $alias;
        }
        // Reserve both the module and its export before following recursive references.
        $module = $this->modules[$path] ??= new TypeModule($path, $short);
        $this->declarations[$path][$export] = '';
        if (is_subclass_of($name, BackedEnum::class)) {
            $values = array_column($name::cases(), 'value', 'name');
            $literals = array_map(json_encode(...), $values);
            $this->declarations[$path][$export] = $literals ? implode(' | ', $literals) : 'never';
            $cases = json_encode($values, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
            $this->cases[$path] = "export const $export = $cases as const\n";

            return $alias;
        }
        $this->declarations[$path][$export] = $this->fields($class, $module, $input);

        return $alias;
    }

    /** @param ReflectionClass<object> $class */
    private function fields(ReflectionClass $class, TypeModule $module, bool $input): string
    {
        $fields = [];
        $unsupported = false;
        $file = Path::makeRelative((string) $class->getFileName(), $this->projectDir);
        foreach ($input ? $this->fields->input($class) : $this->fields->output($class) as $name => $member) {
            $problem = $this->fields->problem($class, $name, $input);
            if ($problem !== null) {
                $this->problems[] = "$file: {$class->name}::\$$name: $problem";
                $unsupported = true;
                continue;
            }
            $wire = $this->names->normalize($name, $class->name, 'json');
            if ($input && $wire === '_form') {
                $this->problems[] = "$file: {$class->name} reserves $wire for liaison. Rename that field.";
            }
            if (isset($fields[$wire])) {
                $this->problems[] = "$file: {$class->name} has multiple properties serialized as '$wire'.";
            }
            $fields[$wire] = TypeModule::field(
                $wire,
                $this->member($member, $module, $input),
                $input && DtoFields::isOptional($class, $name),
            );
        }
        if ($unsupported) {
            return 'unknown';
        }
        if (!$fields || $class->isEnum()) {
            $this->problems[] =
                "$file: {$class->name} "
                . (
                    $class->isEnum()
                        ? 'needs string or integer values. Use a backed enum.'
                        : 'has no fields that the serializer can use. Add public properties.'
                );

            return 'unknown';
        }

        return '{ ' . implode('; ', $fields) . ' }';
    }
}
