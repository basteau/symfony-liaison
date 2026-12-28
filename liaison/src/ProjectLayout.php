<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use InvalidArgumentException;
use Symfony\Component\Filesystem\Path;

/** @internal Project-relative paths used for generation. */
final readonly class ProjectLayout
{
    public string $generated;
    /** @var list<string> */
    public array $pages;

    /**
     * @param list<string> $dtos
     * @param list<string> $pages
     * @param list<string> $analysis
     * @param null|array{domains: non-empty-list<string>, keys_patterns: non-empty-list<string>} $translations
     */
    public function __construct(
        public string $frontend = 'frontend',
        public array $dtos = [],
        array $pages = [],
        public ?array $translations = null,
        public array $analysis = ['src'],
        public ?string $errorPage = null,
    ) {
        $this->generated = "$frontend/generated";
        $this->pages = $pages ?: ["$frontend/pages"];
        self::check($frontend, 'frontend_dir', '~^[\w@. -]+$~Du');
        foreach (['page_dirs' => $this->pages, 'dto_dirs' => $dtos, 'analysis_dirs' => $analysis] as $option => $dirs) {
            foreach ($dirs as $dir) {
                self::check($dir, $option, '~^(?!.*\*\*)[\w@. *-]+$~Du');
                if (Path::isBasePath(strtolower($this->generated), strtolower($dir))) {
                    throw new InvalidArgumentException(
                        "Move '$dir' out of $this->generated. Keep sources separate from generated files.",
                    );
                }
            }
        }
    }

    private static function check(string $path, string $option, string $segment): void
    {
        foreach (explode('/', $path) as $name) {
            if (!preg_match($segment, $name) || $name === '.' || $name === '..') {
                throw new InvalidArgumentException(
                    "Invalid folder '$path' in liaison.$option. Use a path from the project root, such as 'src/Dto'"
                    . ($option === 'frontend_dir' ? '.' : ". A * matches one folder name, as in 'modules/*/Dto'."),
                );
            }
        }
    }

    /** Where a page with this name belongs, without its extension. */
    public function page(string $name): string
    {
        $dir = array_find($this->pages, static fn(string $dir): bool => !str_contains($dir, '*'));
        if ($dir !== null) {
            return "$dir/$name";
        }
        // Each wildcard takes one directory from the start of the page name.
        $dir = $this->pages[0];
        while (str_contains($dir, '*') && str_contains($name, '/')) {
            [$part, $name] = explode('/', $name, 2);
            $dir = substr_replace($dir, $part, (int) strpos($dir, '*'), 1);
        }

        return "$dir/$name";
    }
}
