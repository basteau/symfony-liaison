<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;

/** @internal Check ownership before writing, then prune only previously generated files. */
final readonly class OutputManifest
{
    public string $path;
    /** @var array<string, string> */
    private array $current;
    /** @var array<string, string> */
    private array $stale;

    /** @param list<string> $names */
    public function __construct(
        private string $directory,
        array $names,
    ) {
        $this->path = $directory . '/.liaison-manifest.json';
        OutputPath::check($this->path);
        $previous = is_file($this->path)
            ? json_decode((string) file_get_contents($this->path), flags: JSON_THROW_ON_ERROR)
            : [];
        if (!is_array($previous)) {
            throw new LogicException("Invalid Liaison ownership manifest: $this->path.");
        }

        $owned = [];
        foreach ($previous as $name) {
            $path = OutputPath::file($directory, $name);
            $owned[strtolower($path)] = $path;
        }
        $current = [];
        foreach ($names as $name) {
            $current[strtolower($name)] = OutputPath::file($directory, $name);
            if (is_file("$directory/$name") && !OutputPath::isCurrent($directory, $name, $owned)) {
                throw new LogicException("Refusing to overwrite an untracked file: $directory/$name.");
            }
        }
        $this->current = $current;
        $this->stale = array_diff($owned, $names);
    }

    public function prune(): void
    {
        // On case-insensitive filesystems the old spelling can point to the replacement.
        foreach ($this->stale as $name) {
            $path = $this->directory . '/' . $name;
            if (is_file($path) && !OutputPath::isCurrent($this->directory, $name, $this->current) && !unlink($path)) {
                throw new LogicException("Cannot prune generated file: $path.");
            }
        }
    }
}
