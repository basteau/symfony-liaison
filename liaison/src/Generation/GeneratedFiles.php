<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/** @internal Liaison owns every TypeScript file in this folder, except the UX Translator dump. */
final class GeneratedFiles
{
    /** @param array<string, string> $files */
    public static function write(string $directory, array $files): void
    {
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);

        // Remove stale names first. On a case-insensitive disk they can point to a renamed file.
        $present = (new Finder())
            ->files()
            ->in($directory)
            ->exclude('translations')
            ->name('*.ts');
        foreach ($present as $file) {
            if (!array_key_exists(str_replace('\\', '/', $file->getRelativePathname()), $files)) {
                $filesystem->remove($file->getPathname());
            }
        }

        foreach ($files as $name => $source) {
            $path = $directory . '/' . $name;
            // Vite reloads touched files, so leave unchanged ones alone.
            if (!is_file($path) || file_get_contents($path) !== $source) {
                $filesystem->dumpFile($path, $source);
            }
        }
    }
}
