<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use Symfony\Component\Filesystem\Path;

/** @internal A source-located render, shared return, or shared provider declaration. */
final readonly class PageContractRow
{
    public function __construct(
        public string $file,
        public int $line,
        public InferredValue $props,
        public ?string $name,
        public ?string $owner,
        public string $provider,
        public string $declaration,
    ) {}

    public static function from(mixed $data): self
    {
        if (!is_array($data) || !is_string($data['file'] ?? null) || !is_int($data['line'] ?? null)) {
            throw new LogicException('PHPStan returned an invalid source location.');
        }
        $class = self::text($data, 'class');
        $method = self::text($data, 'method');
        return new self(
            $data['file'],
            $data['line'],
            InferredValue::from($data['props'] ?? null),
            self::text($data, 'name'),
            $class !== null && $method !== null ? "$class::$method" : null,
            self::text($data, 'provider') ?? '',
            self::text($data, 'declaration') ?? '',
        );
    }

    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        return is_string($value) ? $value : null;
    }

    public function location(string $root): string
    {
        return Path::makeRelative($this->file, $root) . ':' . $this->line;
    }
}
