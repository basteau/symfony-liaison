<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

/** @internal Resolve wildcard prefixes the same way in PHP and Vite. */
final readonly class PageSources
{
    public function __construct(
        private ProjectLayout $layout,
    ) {}

    private static function pattern(string $directory): string
    {
        return str_replace('\\*', '([^\/]+)', preg_quote("./$directory/", '/'));
    }

    public function globs(): string
    {
        $groups = [];
        $root = Path::makeRelative('/', '/' . $this->layout->generated);
        foreach ($this->layout->pages as $directory) {
            $pattern = self::pattern($directory);
            $groups[] = "[/^$pattern/, import.meta.glob<DefineComponent>('./$directory/**/*.vue', {base: '$root', import: 'default'})]";
        }
        return implode(",\n", $groups);
    }

    /** @param array<string, string> $contracts */
    public function check(string $root, array $contracts): void
    {
        $found = [];
        foreach ($this->layout->pages as $dir) {
            $pattern = self::pattern($dir);
            foreach (glob(addcslashes(Path::canonicalize($root), '*?[') . "/$dir", GLOB_ONLYDIR) ?: [] as $folder) {
                preg_match("~^$pattern$~", './' . Path::makeRelative($folder, $root) . '/', $matches);
                $prefix = array_slice($matches, 1);
                foreach ((new Finder())
                    ->files()
                    ->in($folder)
                    ->name('*.vue') as $file) {
                    $relative = str_replace('\\', '/', $file->getRelativePathname());
                    $name = implode('/', [...$prefix, substr($relative, 0, -4)]);
                    if (isset($found[$name])) {
                        throw new LogicException("Duplicate page '$name'. Check liaison.page_dirs.");
                    }
                    $found[$name] = true;
                }
            }
        }
        foreach (array_keys($contracts) as $path) {
            $name = substr($path, 6, -3);
            if (str_starts_with($path, 'pages/') && !isset($found[$name])) {
                throw new LogicException("Cannot find '$name.vue'. Check render() and liaison.page_dirs.");
            }
        }
    }
}
