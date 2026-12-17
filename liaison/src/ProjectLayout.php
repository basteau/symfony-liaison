<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use InvalidArgumentException;
use Symfony\Component\Filesystem\Path;

/** @internal Project-relative paths used for generation. */
final readonly class ProjectLayout
{
    public string $generated;
    /** @var array<string, string> */
    public array $pages;

    /**
     * @param list<string> $dtos
     * @param array<string, string> $pages
     */
    public function __construct(
        public string $frontend = 'liaison/frontend',
        ?string $generated = null,
        public array $dtos = [],
        array $pages = [],
        public bool $translations = false,
    ) {
        $this->generated = $generated ?? "$frontend/generated";
        $this->pages = $pages ?: ['*' => "$frontend/pages"];
        $sources = [$frontend, ...array_values($this->pages), ...$dtos];
        foreach ([$this->generated, ...$sources] as $path) {
            if (
                !preg_match('~^[\w@. -]+(?:/[\w@. -]+)*$~Du', $path)
                || Path::canonicalize($path) !== $path
                || str_starts_with($path, '..')
            ) {
                throw new InvalidArgumentException("Expected a project-relative Liaison directory, got '$path'.");
            }
        }
        foreach ($sources as $dir) {
            if (Path::isBasePath(strtolower($this->generated), strtolower($dir))) {
                throw new InvalidArgumentException("liaison.generated_dir must not contain source directory '$dir'.");
            }
        }
        foreach (array_keys($this->pages) as $prefix) {
            if ($prefix !== '*' && !preg_match('~^[\w-]+(?:/[\w-]+)*$~D', (string) $prefix)) {
                throw new InvalidArgumentException("Invalid Liaison prefix '$prefix'. Use * for the root.");
            }
        }
    }
}
