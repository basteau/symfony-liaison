<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;

/** @internal Project structural PHPStan types through serializer-aware DTO declarations. */
final readonly class InferredType
{
    public function __construct(
        private TypeScript $types,
        private TypeModule $module,
        private string $location,
    ) {}

    public function of(InferredValue $type): string
    {
        return match ($type->kind) {
            'error' => throw new LogicException("$this->location: $type->text."),
            'selected' => $this->of($type->item ?? throw new LogicException('Missing selected type.')),
            'union' => self::union(array_map($this->of(...), $type->variants)),
            'literal' => json_encode(
                $type->literal,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
            ),
            'scalar' => $type->text,
            'class' => (new WireType(
                $this->types,
                $this->module,
                false,
                fn(string $problem): never => throw new LogicException("$this->location: page prop $problem"),
            ))->object($type->text),
            'array' => $this->collection($type),
            'shape' => $this->shape($type),
            default => throw new LogicException("$this->location: unsupported inferred type."),
        };
    }

    private function collection(InferredValue $type): string
    {
        $value = $this->of($type->item ?? throw new LogicException('Missing array value type.'));
        if ($type->list) {
            return "($value)[]";
        }
        $key = $this->of($type->key ?? throw new LogicException('Missing array key type.'));
        if (!in_array($key, ['string', 'number', 'number | string', 'string | number'], true)) {
            throw new LogicException("$this->location: unsupported array key type '$key'.");
        }
        return "Record<$key, $value>";
    }

    private function shape(InferredValue $type): string
    {
        $tuple = true;
        foreach ($type->fields as $index => $field) {
            $tuple = $tuple && $field->key === $index && !$field->optional;
        }
        $fields = [];
        foreach ($type->fields as $field) {
            $value = $this->of($field->value);
            $fields[] = $tuple ? $value : TypeModule::field((string) $field->key, $value, $field->optional);
        }
        return $tuple ? '[' . implode(', ', $fields) . ']' : '{ ' . implode('; ', $fields) . ' }';
    }

    /** @param list<string> $parts */
    public static function union(array $parts): string
    {
        $parts = array_values(array_unique($parts));
        usort($parts, static fn(string $a, string $b): int => ($a === 'null') <=> ($b === 'null') ?: strcmp($a, $b));
        return implode(' | ', $parts);
    }

    public static function optional(InferredValue $type): bool
    {
        if ($type->kind === 'selected') {
            return $type->optional;
        }
        foreach ($type->variants as $part) {
            if (self::optional($part)) {
                return true;
            }
        }
        return false;
    }
}
