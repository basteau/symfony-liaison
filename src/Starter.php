<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/** @internal Apply the host layout to the starter. */
final readonly class Starter
{
    public const string DIRECTORY = __DIR__ . '/../install';

    public function __construct(
        private ProjectLayout $layout,
        private Filesystem $fs,
    ) {}

    public function ignoreGeneratedFiles(string $projectDir, SymfonyStyle $io): void
    {
        $generated = $this->layout->generated;
        $file = dirname("$projectDir/$generated") . '/.gitignore';
        if (is_link($file)) {
            $io->warning("Skipped symlink $file. Ignore /$generated/ in Git.");
            return;
        }

        $rule = '/' . basename($generated) . '/';
        $existing = is_file($file) ? $this->fs->readFile($file) : '';
        $newline = str_contains($existing, "\r\n") ? "\r\n" : "\n";
        if (!in_array($rule, explode($newline, $existing), true)) {
            $separator = $existing === '' || str_ends_with($existing, "\n") ? '' : $newline;
            $this->fs->appendToFile($file, $separator . $rule . $newline);
            $io->writeln("Added $rule to $file");
        }
    }

    public function render(string $path): string
    {
        $source = $this->fs->readFile(self::DIRECTORY . '/' . $path);
        $frontend = $this->layout->frontend;
        if ($path === 'frontend/tsconfig.json') {
            $includes = ['**/*.ts', '**/*.vue', Path::makeRelative('/vite.config.mts', '/' . $frontend)];
            foreach ($this->layout->pages as $pageDir) {
                if (!str_starts_with($pageDir, $frontend . '/')) {
                    $includes[] = Path::makeRelative('/' . $pageDir, '/' . $frontend) . '/**/*.vue';
                }
            }
            $config = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($config)) {
                throw new \LogicException('Invalid starter tsconfig.json.');
            }
            $config['include'] = $includes;
            return json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        }
        return strtr($source, [
            'frontend/generated' => $this->layout->generated,
            './frontend/app.ts' => "./$frontend/app.ts",
        ]);
    }
}
