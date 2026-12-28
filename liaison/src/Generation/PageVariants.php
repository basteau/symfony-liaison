<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;

/** @internal Merge page callsites or one shared provider's returns, making absent keys optional. */
final readonly class PageVariants
{
    public function __construct(
        private TypeScript $types,
        private string $root,
    ) {}

    /**
     * @param list<PageContractRow> $rows
     * @return array<string, array{type: string, optional: bool, location: string}>
     */
    public function merge(array $rows, TypeModule $module): array
    {
        $variants = [];
        foreach ($rows as $row) {
            $location = $row->location($this->root);
            foreach ($this->variants($row->props, $location) as $shape) {
                $fields = [];
                foreach ($shape as $field) {
                    $key = $field->key;
                    if (!is_string($key) || trim($key) === '' || in_array($key, ['errors', 'liaison'], true)) {
                        throw new LogicException(
                            "$location: invalid or reserved prop '$key'. Use named props other than errors and liaison.",
                        );
                    }
                    $report = function (string $problem) use ($location, $key): string {
                        $this->types->problems[] = "$location: prop '$key' $problem";

                        return 'never';
                    };
                    $fields[$key] = [
                        'type' => (new InferredType($this->types, $module, $report))->of($field->value),
                        'optional' => $field->optional || InferredType::optional($field->value),
                        'location' => $location,
                    ];
                }
                $variants[] = $fields;
            }
        }
        return $this->combine($variants);
    }

    /**
     * @param list<array<string, array{type: string, optional: bool, location: string}>> $variants
     * @return array<string, array{type: string, optional: bool, location: string}>
     */
    private function combine(array $variants): array
    {
        $parts = [];
        foreach ($variants as $fields) {
            foreach ($fields as $key => $field) {
                $parts[$key][] = $field;
            }
        }
        $merged = [];
        foreach ($parts as $key => $fields) {
            $merged[$key] = [
                'type' => InferredType::union(array_column($fields, 'type')),
                'optional' =>
                    count($fields) < count($variants) || in_array(true, array_column($fields, 'optional'), true),
                'location' => $fields[0]['location'],
            ];
        }
        ksort($merged);
        return $merged;
    }

    /** @return list<list<InferredField>> */
    private function variants(InferredValue $type, string $location): array
    {
        if ($type->kind === 'shape') {
            return [$type->fields];
        }
        if ($type->kind === 'union') {
            $variants = [];
            foreach ($type->variants as $part) {
                array_push($variants, ...$this->variants($part, $location));
            }
            return $variants;
        }
        throw new LogicException(
            "$location: props must have a statically known array shape. Write the array in the render() call, or "
            . 'describe it with PHPDoc such as @return array{project: ProjectView}.',
        );
    }

    /** @param array<string, array{type: string, optional: bool, location: string}> $fields */
    public static function shape(array $fields): string
    {
        $members = array_map(static fn(string $name): string => TypeModule::field(
            $name,
            $fields[$name]['type'],
            $fields[$name]['optional'],
            $fields[$name]['location'],
        ), array_keys($fields));
        return '{ ' . implode('; ', $members) . ' }';
    }
}
