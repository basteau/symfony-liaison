<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use phpDocumentor\Reflection\Types\ContextFactory;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PhpToken;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Component\TypeInfo\TypeContext\TypeContextFactory;

/** @internal Discover page DTOs and resolve list item names in their declaring namespace. */
final readonly class Source
{
    public function __construct(
        private TypeContextFactory $contexts = new TypeContextFactory(),
    ) {}

    /** @return iterable<class-string> */
    public function dtos(string $root, string $dir): iterable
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

    public function listItem(ReflectionProperty $member, bool $input = false): string
    {
        $class = $member->getDeclaringClass();
        $pattern = 'list<\s*([\w\\\\]+)\s*>';
        $param = '~@param\s+' . $pattern . '\s+\$' . $member->name . '\b~';
        if (
            !preg_match("~@var\\s+{$pattern}~", (string) $member->getDocComment(), $match)
            && !preg_match($param, (string) $class->getConstructor()?->getDocComment(), $match)
        ) {
            throw new LogicException(
                "Annotate {$member->class}::{$member->name} with /** @var list<Item> */ so Liaison knows the array element type.",
            );
        }
        $name = $match[1];
        if (in_array($name, ['string', 'int', 'float', 'bool'], strict: true)) {
            return $name;
        }

        $item = $this->contexts->createFromClassName($class->name)->normalize($name);
        if (!class_exists($item)) {
            throw new LogicException(
                "Cannot resolve list<{$name}> on {$class->name}::{$member->name}. "
                . 'Check the import or use a fully qualified name such as list<\App\Dto\Item>.',
            );
        }

        // FrameworkBundle only lets the serializer read list<Item> when both packages are installed.
        if ($input && !(class_exists(PhpDocParser::class) && class_exists(ContextFactory::class))) {
            throw new LogicException(
                "{$member->class}::{$member->name} would reach the controller as plain arrays. "
                . 'Run composer require symfony/serializer-pack.',
            );
        }

        return $item;
    }
}
