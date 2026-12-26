<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use PhpToken;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\Filesystem\Path;

/** @internal The project-relative file and line of a PHP declaration. */
final class SourceLocation
{
    /** @var array<string, list<array{string, int}>> Variables and enum cases with their line, by file. */
    private array $names = [];

    public function __construct(
        private readonly string $root,
    ) {}

    public function of(
        ReflectionClass|ReflectionClassConstant|ReflectionMethod|ReflectionParameter|ReflectionProperty $source,
    ): ?string {
        $scope = match (true) {
            $source instanceof ReflectionParameter => $source->getDeclaringFunction(),
            $source instanceof ReflectionProperty,
            $source instanceof ReflectionClassConstant,
                => $source->getDeclaringClass(),
            default => $source,
        };
        $file = $scope->getFileName();
        if (!$file) {
            return null;
        }
        $line = (int) $scope->getStartLine();
        if ($scope !== $source) {
            $name = $source instanceof ReflectionClassConstant ? $source->name : "\$$source->name";
            $line = $this->line($file, $line, $name);
        }

        return Path::makeRelative($file, $this->root) . ":$line";
    }

    /** Reflection has no line for a property, parameter or case, but it is the first use of its name. */
    private function line(string $file, int $start, string $name): int
    {
        foreach ($this->names[$file] ??= self::scan((string) file_get_contents($file)) as [$found, $line]) {
            if ($found === $name && $line >= $start) {
                return $line;
            }
        }

        return $start;
    }

    /** @return list<array{string, int}> */
    private static function scan(string $source): array
    {
        $names = [];
        $previous = null;
        foreach (PhpToken::tokenize($source) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }
            if ($token->id === T_VARIABLE || $previous === T_CASE) {
                $names[] = [$token->text, $token->line];
            }
            $previous = $token->id;
        }

        return $names;
    }
}
