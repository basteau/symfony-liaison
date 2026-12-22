<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use PhpToken;
use ReflectionClass;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

/** @internal Discover page DTOs without a naming convention. */
final class Source
{
    /** @return iterable<class-string> */
    public static function dtos(string $root, string $dir): iterable
    {
        $directories = glob(addcslashes(Path::canonicalize($root), '*?[') . "/$dir", GLOB_ONLYDIR);
        if (!$directories) {
            throw new LogicException("Cannot find '$dir'. Check liaison.dto_dirs.");
        }
        $files = (new Finder())
            ->files()
            ->in($directories)
            ->name('*.php');
        foreach ($files as $file) {
            foreach (self::declarations($file->getContents()) as $name) {
                if (!class_exists($name)) {
                    throw new LogicException("Cannot autoload {$name} in {$file}. Check the namespace and file name.");
                }
                if (!(new ReflectionClass($name))->isAbstract()) {
                    yield $name;
                }
            }
        }
    }

    /** @return iterable<string> */
    private static function declarations(string $source): iterable
    {
        $prefix = '';
        $previous = null;
        foreach (PhpToken::tokenize($source, TOKEN_PARSE) as $token) {
            if ($token->isIgnorable()) {
                continue;
            }

            if ($previous === T_NAMESPACE) {
                $prefix = $token->text === '{' ? '' : $token->text . '\\';
            }
            // Only named declarations have an identifier immediately after class or enum.
            if ($token->id === T_STRING && in_array($previous, [T_CLASS, T_ENUM], strict: true)) {
                yield $prefix . $token->text;
            }
            $previous = $token->id;
        }
    }
}
