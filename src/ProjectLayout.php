<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use InvalidArgumentException;
use Symfony\Component\Filesystem\Path;

/** @internal Project-relative paths shared by installation and generation. */
final readonly class ProjectLayout
{
    public string $generated;
    /** @var array<string, string> */
    public array $pages;

    /**
     * @param list<string> $dtos
     * @param array<string, string> $pages
     * @param array<string, string> $namespaces
     */
    public function __construct(
        public string $frontend = 'frontend',
        ?string $generated = null,
        public array $dtos = ['src/Dto/Frontend'],
        array $pages = [],
        public array $namespaces = ['*' => 'App'],
    ) {
        $this->generated = $generated ?? "$frontend/generated";
        $this->pages = $pages ?: ['*' => "$frontend/pages"];
        foreach ([$frontend, $this->generated, ...array_values($this->pages), ...$dtos] as $path) {
            if (
                !preg_match('~^[\w@.-]+(?:/[\w@.-]+)*$~D', $path)
                || Path::canonicalize($path) !== $path
                || str_starts_with($path, '..')
            ) {
                throw new InvalidArgumentException("Expected a project-relative Liaison directory, got '$path'.");
            }
        }
        foreach ([...array_keys($this->pages), ...array_keys($namespaces)] as $prefix) {
            if ($prefix !== '*' && !preg_match('~^[\w-]+(?:/[\w-]+)*$~D', (string) $prefix)) {
                throw new InvalidArgumentException("Invalid Liaison prefix '$prefix'. Use * for the root.");
            }
        }
        foreach ($namespaces as $namespace) {
            if (!preg_match('~^[a-zA-Z_]\w*(?:\\\\[a-zA-Z_]\w*)*$~D', $namespace)) {
                throw new InvalidArgumentException("Invalid PHP namespace '$namespace'.");
            }
        }
    }

    /** @return array<string, string> */
    public function imports(): array
    {
        $imports = ['#liaison' => "./$this->generated/liaison.ts"];
        foreach ($this->namespaces as $prefix => $namespace) {
            $key = $prefix === '*' ? '#liaison/*' : "#liaison/$prefix/*";
            $imports[$key] = "./$this->generated/" . str_replace('\\', '/', $namespace) . '/*.ts';
        }
        return $imports;
    }

    public function isPublic(string $class): bool
    {
        foreach ($this->namespaces as $namespace) {
            if (str_starts_with($class, $namespace . '\\')) {
                return true;
            }
        }
        return false;
    }

    public function pageGlobs(): string
    {
        $groups = [];
        foreach ($this->pages as $prefix => $directory) {
            $base = Path::makeRelative('/' . $directory, '/' . $this->generated);
            $base = str_starts_with($base, '../') ? $base : './' . $base;
            $prefix = $prefix === '*' ? '' : $prefix . '/';
            $groups[] = "['$prefix', import.meta.glob<DefineComponent>('./**/*.vue', {base: '$base', import: 'default'})]";
        }
        return implode(",\n", $groups);
    }
}
