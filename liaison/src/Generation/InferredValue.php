<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;

/** @internal Validate the subprocess boundary once, before projecting any public types. */
final class InferredValue
{
    public string $kind = '';
    public string $text = '';
    public string|int|float|bool|null $literal = null;
    public bool $optional = false;
    public bool $list = false;
    public ?self $item = null;
    public ?self $key = null;
    /** @var list<self> */
    public array $variants = [];
    /** @var list<InferredField> */
    public array $fields = [];

    public static function from(mixed $data): self
    {
        if (!is_array($data)) {
            throw new LogicException('PHPStan returned an invalid structural type.');
        }
        $node = new self();
        foreach (['error', 'scalar', 'class'] as $kind) {
            if (is_string($data[$kind] ?? null)) {
                $node->kind = $kind;
                $node->text = $data[$kind];
                return $node;
            }
        }
        if (array_key_exists('literal', $data)) {
            $literal = $data['literal'];
            if (!is_scalar($literal) && $literal !== null) {
                throw new LogicException('PHPStan returned an invalid literal.');
            }
            $node->kind = 'literal';
            $node->literal = $literal;
            return $node;
        }
        return self::compound($node, $data);
    }

    private static function compound(self $node, array $data): self
    {
        if (array_key_exists('selected', $data)) {
            $node->kind = 'selected';
            $node->item = self::from($data['selected']);
            $node->optional = ($data['optional'] ?? null) === true;
        } elseif (is_array($data['union'] ?? null)) {
            $node->kind = 'union';
            $node->variants = array_values(array_map(self::from(...), $data['union']));
        } elseif (is_array($data['shape'] ?? null)) {
            $node->kind = 'shape';
            $node->fields = array_values(array_map(InferredField::from(...), $data['shape']));
        } elseif (array_key_exists('array', $data)) {
            $node->kind = 'array';
            $node->item = self::from($data['array']);
            $node->key = self::from($data['key'] ?? null);
            $node->list = ($data['list'] ?? null) === true;
        } else {
            throw new LogicException('PHPStan returned an unsupported structural type.');
        }
        return $node;
    }
}
