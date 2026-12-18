<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Symfony\Component\Filesystem\Filesystem;

/** @internal Only a successful manifest grants ownership for future pruning. */
final class GeneratedFiles
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {}

    /** @param array<string, string> $files */
    public function write(string $directory, array $files): void
    {
        $directory = rtrim($directory, '/');
        OutputPath::check($directory, true);
        ksort($files);
        $names = array_keys($files);
        $manifest = new OutputManifest($directory, $names);
        $created = [];
        try {
            // Complete all writes before any pruning or manifest advancement.
            foreach ($files as $name => $source) {
                $path = $directory . '/' . $name;
                $new = !is_file($path);
                $this->writeChanged($path, $source);
                if ($new) {
                    $created[$path] = $source;
                }
            }
            $manifest->prune();
            $this->writeChanged($manifest->path, json_encode($names, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
        } catch (\Throwable $error) {
            // A retry would otherwise refuse these new files as untracked.
            foreach ($created as $path => $source) {
                if (is_file($path) && !is_link($path) && file_get_contents($path) === $source) {
                    unlink($path);
                }
            }
            throw $error;
        }
    }

    private function writeChanged(string $file, string $source): void
    {
        if (!is_file($file) || file_get_contents($file) !== $source) {
            $this->filesystem->dumpFile($file, $source);
        }
    }
}
