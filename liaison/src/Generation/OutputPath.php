<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;

/** @internal Validate paths from the previous manifest just like newly discovered modules. */
final class OutputPath
{
    public static function file(string $directory, mixed $name): string
    {
        if (
            !is_string($name)
            || !preg_match('~^(?:[a-zA-Z0-9_$-]+/)*[a-zA-Z0-9_$.-]+\\.ts$~D', $name)
            || str_contains($name, '..')
        ) {
            throw new LogicException('Unsafe generated path in Liaison output or ownership manifest.');
        }
        self::check($directory . '/' . $name);
        return $name;
    }

    /** @param array<string, string> $current */
    public static function isCurrent(string $directory, string $name, array $current): bool
    {
        $path = $current[strtolower($name)] ?? null;
        return (
            $path !== null
            && is_file("$directory/$path")
            && fileinode("$directory/$name") === fileinode("$directory/$path")
        );
    }

    public static function check(string $path, bool $directory = false): void
    {
        for ($current = $path; $current !== dirname($current); $current = dirname($current)) {
            if (is_link($current)) {
                throw new LogicException("Refusing symlink in generated path: $current.");
            }
        }
        if (file_exists($path) && !($directory ? is_dir($path) : is_file($path))) {
            throw new LogicException("Not a regular generated file: $path.");
        }
    }
}
