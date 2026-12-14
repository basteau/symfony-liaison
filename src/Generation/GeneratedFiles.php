<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use Symfony\Component\Filesystem\Filesystem;

/** @internal Only a successful manifest grants ownership for future pruning. */
final class GeneratedFiles
{
    private const MANIFEST = '.liaison-manifest.json';

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {}

    /** @param array<string, string> $files */
    public function write(string $directory, array $files): void
    {
        $directory = rtrim($directory, '/');
        $this->checkPath($directory, true);
        $manifest = $directory . '/' . self::MANIFEST;
        $this->checkPath($manifest);
        $previous = is_file($manifest)
            ? json_decode((string) file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR)
            : [];
        if (!is_array($previous) || !array_is_list($previous)) {
            throw new LogicException("Invalid Liaison ownership manifest: $manifest.");
        }
        ksort($files);
        foreach ([...array_keys($files), ...$previous] as $name) {
            if (
                !is_string($name)
                || !preg_match('~^(?:[a-zA-Z0-9_$-]+/)*[a-zA-Z0-9_$.-]+\\.ts$~D', $name)
                || str_contains($name, '..')
            ) {
                throw new LogicException('Unsafe generated path in Liaison output or ownership manifest.');
            }
            $this->checkPath($directory . '/' . $name);
        }
        $filesystem = $this->filesystem;
        // Complete all writes before any pruning or manifest advancement.
        foreach ($files as $name => $source) {
            $this->writeChanged($filesystem, $directory . '/' . $name, $source);
        }
        foreach ($previous as $name) {
            if (is_string($name) && !array_key_exists($name, $files)) {
                $stale = $directory . '/' . $name;
                if (is_file($stale) && !unlink($stale)) {
                    throw new LogicException("Cannot prune generated file: $stale.");
                }
            }
        }
        $this->writeChanged(
            $filesystem,
            $manifest,
            json_encode(array_keys($files), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n",
        );
    }

    private function writeChanged(Filesystem $filesystem, string $file, string $source): void
    {
        if (!is_file($file) || file_get_contents($file) !== $source) {
            $filesystem->dumpFile($file, $source);
        }
    }

    private function checkPath(string $path, bool $directory = false): void
    {
        for ($current = $path; $current !== '.' && $current !== '/'; $current = dirname($current)) {
            if (is_link($current)) {
                throw new LogicException("Refusing symlink in generated path: $current.");
            }
        }
        if (file_exists($path) && !($directory ? is_dir($path) : is_file($path))) {
            throw new LogicException("Not a regular generated file: $path.");
        }
    }
}
