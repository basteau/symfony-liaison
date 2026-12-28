<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

/** @internal Import every page file, and compare its props with what Symfony renders. */
final readonly class PageSources
{
    public function __construct(
        private ProjectLayout $layout,
    ) {}

    private static function pattern(string $directory): string
    {
        return str_replace('\\*', '([^\/]+)', preg_quote("./$directory/", '/'));
    }

    /**
     * One import per page file, and one type check per page that Symfony renders.
     *
     * @param array<string, string> $contracts
     * @param array<string, string> $locations Where PHP renders each page.
     * @return array<string, string>
     */
    public function modules(string $root, array $contracts, array $locations = []): array
    {
        $found = $this->find($root);
        $extension = $found ? pathinfo(reset($found), PATHINFO_EXTENSION) : '{vue,tsx,svelte}';
        $missing = [];
        foreach (array_keys($contracts) as $path) {
            $name = substr($path, 6, -5);
            if (str_starts_with($path, 'pages/') && !isset($found[$name])) {
                $source = $locations[$name] ?? 'liaison.error_page';
                $file = $this->layout->page($name) . ".$extension";
                $missing[] = "$source renders '$name', but $file does not exist. Create it, or correct the name.";
            }
        }
        if ($missing) {
            throw new LogicException(implode("\n", $missing));
        }

        $pages = $checks = '';
        foreach ($found as $name => $file) {
            $import = "import('" . Path::makeRelative($file, $this->layout->generated) . "')";
            $pages .= "  '$name': () => $import,\n";
            if (isset($contracts["pages/$name.d.ts"])) {
                $checks .= "  Check<typeof $import.default, import('./pages/$name').Props & Shared>, // $name\n";
            }
        }
        $modules = ['pages.ts' => "export const pages = {\n$pages}\n"];
        if ($checks !== '') {
            $modules['pages.check.ts'] = <<<TS
                import type { Check } from './runtime/page'
                import type { SharedProps } from './shared'
                // Messages per field, or per field in each error bag.
                type Errors = Record<string, string> & Record<string, Record<string, string>>
                type Shared = SharedProps & { errors: Errors }
                export type Checks = [
                $checks]

                TS;
        }

        return $modules;
    }

    /** The adapter that renders these pages. A Vue or Svelte app can also have JSX pages. */
    public function framework(string $root): ?string
    {
        $extensions = array_map(static fn(string $file): string => pathinfo(
            $file,
            PATHINFO_EXTENSION,
        ), $this->find($root));

        return match (true) {
            in_array('vue', $extensions, true) => 'vue',
            in_array('svelte', $extensions, true) => 'svelte',
            $extensions !== [] => 'react',
            default => null,
        };
    }

    /** @return array<string, string> Project-relative files by page name. */
    public function find(string $root): array
    {
        $found = [];
        foreach ($this->layout->pages as $dir) {
            $pattern = self::pattern($dir);
            foreach (glob(addcslashes(Path::canonicalize($root), '*?[') . "/$dir", GLOB_ONLYDIR) ?: [] as $folder) {
                preg_match("~^$pattern$~", './' . Path::makeRelative($folder, $root) . '/', $matches);
                $prefix = array_slice($matches, 1);
                $files = (new Finder())
                    ->files()
                    ->in($folder)
                    ->name('/^[\w-]+\.(vue|svelte|tsx|jsx)$/');
                foreach ($files as $file) {
                    $relative = str_replace('\\', '/', $file->getRelativePathname());
                    $name = implode('/', [...$prefix, substr($relative, 0, -strlen($file->getExtension()) - 1)]);
                    if (isset($found[$name])) {
                        throw new LogicException("Duplicate page '$name'. Check liaison.page_dirs.");
                    }
                    $found[$name] = Path::makeRelative($file->getPathname(), $root);
                }
            }
        }
        ksort($found);

        return $found;
    }
}
