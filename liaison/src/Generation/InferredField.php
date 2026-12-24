<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;

/** @internal One field in a statically inferred PHP array shape. */
final readonly class InferredField
{
    public function __construct(
        public int|string $key,
        public bool $optional,
        public InferredValue $value,
    ) {}

    public static function from(mixed $data): self
    {
        if (!is_array($data) || !is_bool($data['optional'] ?? null)) {
            throw new LogicException('PHPStan returned an invalid shape field.');
        }
        $key = $data['key'] ?? null;
        if (!is_int($key) && !is_string($key)) {
            throw new LogicException('PHPStan returned an invalid shape key.');
        }
        return new self($key, $data['optional'], InferredValue::from($data['value'] ?? null));
    }
}
