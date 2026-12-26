<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use BackedEnum;
use Basteau\Liaison\Runtime\MappedInput;
use ReflectionClass;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ArrayShapeType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;
use Symfony\Component\Validator\Constraint;

/** @internal Emit the name and native attributes of every control that a write action can receive. */
final readonly class FormFields
{
    private TypeResolver $resolver;

    /** @param bool $camelCase React's spelling of HTML attributes. */
    public function __construct(
        private DtoFields $fields,
        private NameConverterInterface $names,
        private FieldRules $rules,
        private SourceLocation $locations,
        private bool $camelCase = false,
    ) {
        $this->resolver = TypeResolver::create();
    }

    /** The TypeScript type of the object that source() returns. */
    public static function type(string $source): string
    {
        return (string) preg_replace(
            ['~\((index\d*)\) =>~', '~\((key\d*)\) =>~', '~\$\{index\d*\}~', '~\$\{key\d*\}~'],
            ['($1: number) =>', '($1: string) =>', '${number}', '${string}'],
            $source,
        );
    }

    /** A JavaScript object, or null when the action receives no fields. */
    public function source(MappedInput $input): ?string
    {
        $fields = [];
        if ($input->dto !== null && !$input->list) {
            $fields = $this->members($input->dto, '', FieldRules::groups($input->groups), 1);
        }
        foreach ($input->files as $name => $parameter) {
            $attributes = UploadAttributes::of($parameter);
            $fields[] = TypeModule::field(
                $name,
                $this->control(isset($attributes['multiple']) ? $name . '[]' : $name, $attributes),
                location: $this->locations->of($parameter),
            );
        }

        return $fields ? '{ ' . implode(', ', $fields) . ' }' : null;
    }

    /**
     * @param class-string $class
     * @param list<string> $groups Empty when Symfony doesn't validate this object.
     * @return list<string>
     */
    private function members(string $class, string $path, array $groups, int $depth): array
    {
        $members = [];
        foreach ($this->fields->input(new ReflectionClass($class)) as $name => $member) {
            $wire = $this->names->normalize($name, $class, 'json');
            // Inertia reads these characters as a path, so no control can send such a field.
            if (strpbrk($wire, '.[]\\"`$') !== false) {
                continue;
            }
            $constraints = $this->rules->constraints($class, $name, $groups);
            $nested = $this->rules->cascades($class, $name) ? $groups : [];
            $type = $this->resolver->resolve($member);
            $field = $this->field($type, ltrim("$path.$wire", '.'), $constraints, $nested, $depth);
            if ($field !== null) {
                $members[] = TypeModule::field($wire, $field, location: $this->locations->of($member));
            }
        }

        return $members;
    }

    /**
     * @param string $path The control's name, with an index or key as a JavaScript placeholder.
     * @param list<Constraint> $constraints
     * @param list<string> $nested Validation groups of the objects inside.
     */
    private function field(Type $type, string $path, array $constraints, array $nested, int $depth): ?string
    {
        $nullable = $type instanceof NullableType;
        if ($nullable) {
            $type = $type->getWrappedType();
        }
        if ($type instanceof CollectionType) {
            return $this->collection($type, $path, $nested, $depth);
        }
        if ($type instanceof ObjectType && !self::isValue($type->getClassName())) {
            $members = $this->members($type->getClassName(), $path, $nested, $depth);

            return '{ ' . implode(', ', $members) . ' }';
        }

        return $this->control($path, FieldAttributes::of($type, $nullable, $constraints));
    }

    /** @param list<string> $nested */
    private function collection(CollectionType $type, string $path, array $nested, int $depth): ?string
    {
        // A shape or an untyped array has no single kind of item to render a control for.
        $value = $type->getCollectionValueType();
        if ($type instanceof ArrayShapeType || (string) $value === 'mixed') {
            return null;
        }
        $map = (string) $type->getCollectionKeyType() === 'string';
        $item = $value instanceof NullableType ? $value->getWrappedType() : $value;
        $scalar =
            !$item instanceof CollectionType && (!$item instanceof ObjectType || self::isValue($item->getClassName()));
        if ($scalar && !$map) {
            return $this->control($path . '[]', []);
        }
        $argument = ($map ? 'key' : 'index') . ($depth === 1 ? '' : $depth);
        $field = $this->field($value, "$path.\${{$argument}}", [], $nested, $depth + 1);

        return $field === null ? null : "($argument) => ($field)";
    }

    /** Whether one control holds the object: a backed enum, date or UID. */
    private static function isValue(string $class): bool
    {
        return is_subclass_of($class, BackedEnum::class) || StringObject::is($class);
    }

    /** @param array<string, bool|float|int|string> $attributes */
    private function control(string $name, array $attributes): string
    {
        $quote = str_contains($name, '${') ? '`' : '"';
        $source = ['name: ' . $quote . $name . $quote];
        foreach ($attributes as $attribute => $value) {
            if ($this->camelCase) {
                $attribute = ['minlength' => 'minLength', 'maxlength' => 'maxLength'][$attribute] ?? $attribute;
            }
            $source[] = "$attribute: " . json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }

        return '{ ' . implode(', ', $source) . ' }';
    }
}
