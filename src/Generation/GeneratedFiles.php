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
        OutputPath::check($directory, true);
        $manifest = $directory . '/' . self::MANIFEST;
        OutputPath::check($manifest);
        $previous = is_file($manifest)
            ? json_decode((string) file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR)
            : [];
        if (!is_array($previous) || !array_is_list($previous)) {
            throw new LogicException("Invalid Liaison ownership manifest: $manifest.");
        }
        ksort($files);
        $current = [];
        foreach (array_keys($files) as $name) {
            $current[strtolower($name)] = OutputPath::file($directory, $name);
        }
        $previous = array_map(static fn(mixed $name): string => OutputPath::file($directory, $name), $previous);
        $filesystem = $this->filesystem;
        // Complete all writes before any pruning or manifest advancement.
        foreach ($files as $name => $source) {
            $this->writeChanged($filesystem, $directory . '/' . $name, $source);
        }
        // On a case-insensitive filesystem the old spelling can point to the file just written.
        foreach ($previous as $name) {
            if (!array_key_exists($name, $files)) {
                $stale = $directory . '/' . $name;
                if (is_file($stale) && !OutputPath::isCurrent($directory, $name, $current) && !unlink($stale)) {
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
}
