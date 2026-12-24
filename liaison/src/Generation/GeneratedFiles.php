<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/** @internal Publish only changed files, never clean the host directory. */
final class GeneratedFiles
{
    /** @param array<string, string> $files */
    public static function write(string $directory, array $files): void
    {
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);

        $manifest = '.liaison.json';
        $index = "$directory/$manifest";
        if (is_link($directory) || is_link($index)) {
            throw new LogicException("Refusing to publish through a symlink in $directory.");
        }
        /** @var array<string, string> $owned */
        $owned = is_file($index) ? json_decode($filesystem->readFile($index), true, flags: JSON_THROW_ON_ERROR) : [];
        ksort($files);
        $files[$manifest] = json_encode(array_map(static fn(string $source): string => hash(
            'sha256',
            $source,
        ), $files), JSON_THROW_ON_ERROR);
        $changes = [];
        // Include stale entries first for case-only renames on insensitive filesystems.
        foreach (array_diff_key($owned, $files) + $files as $name => $_) {
            $path = self::path($directory, $name);
            $before = is_file($path) ? $filesystem->readFile($path) : null;
            $after = $files[$name] ?? null;
            if ($before === $after) {
                continue;
            }
            if ($before !== null && $name !== $manifest && ($owned[$name] ?? null) !== hash('sha256', $before)) {
                throw new LogicException("Move the existing or edited file $path before regenerating.");
            }
            $changes[$path] = [$before, $after];
        }
        self::publish($filesystem, $changes);
    }

    /** @param array<string, array{?string, ?string}> $changes */
    private static function publish(Filesystem $filesystem, array $changes): void
    {
        $undo = [];
        try {
            foreach ($changes as $path => [$before, $after]) {
                $after === null ? $filesystem->remove($path) : $filesystem->dumpFile($path, $after);
                $undo[$path] = $before;
            }
        } catch (Throwable $error) {
            foreach (array_reverse($undo, true) as $path => $before) {
                $before === null ? $filesystem->remove($path) : $filesystem->dumpFile($path, $before);
            }
            throw $error;
        }
    }

    private static function path(string $directory, string $name): string
    {
        $path = $directory . '/' . $name;
        if (str_contains($name, '..') || str_contains($name, '\\') || is_dir($path) || is_link($path)) {
            throw new LogicException("Unsafe generated path: $path.");
        }
        for ($parent = dirname($path); strlen($parent) > strlen($directory); $parent = dirname($parent)) {
            if (is_link($parent) || is_file($parent)) {
                throw new LogicException("Unsafe generated directory: $parent.");
            }
        }
        return $path;
    }
}
