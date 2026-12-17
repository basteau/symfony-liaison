<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use PhpParser\NameContext;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use ReflectionProperty;
use Symfony\Component\Config\Resource\GlobResource;

/** @internal Resolve imports once per source file, including those used in PHPDoc. */
final class Source
{
    private readonly Parser $parser;

    /** @var array<string, array{list<string>, NameContext}> */
    private array $files = [];

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    /** @return iterable<class-string> */
    public function dtos(string $directory): iterable
    {
        foreach (new GlobResource($directory, '/**/*.php', true) as $file => $_) {
            [$classes] = $this->read($file);
            foreach ($classes as $name) {
                if (!class_exists($name)) {
                    throw new LogicException("Cannot autoload $name in $file. Check the namespace and file name.");
                }

                yield $name;
            }
        }
    }

    /** @return array{list<string>, NameContext} */
    private function read(string $file): array
    {
        if (!isset($this->files[$file])) {
            $resolver = new NameResolver();
            $nodes = $this->parser->parse((string) file_get_contents($file)) ?? [];
            $resolved = (new NodeTraverser($resolver))->traverse($nodes);
            $classes = [];
            foreach ((new NodeFinder())->findInstanceOf($resolved, Stmt\ClassLike::class) as $node) {
                if (
                    $node instanceof Stmt\Enum_
                    || $node instanceof Stmt\Class_ && !$node->isAnonymous() && !$node->isAbstract()
                ) {
                    $classes[] = (string) $node->namespacedName;
                }
            }
            $this->files[$file] = [$classes, $resolver->getNameContext()];
        }

        return $this->files[$file];
    }

    public function listItem(ReflectionProperty $member): string
    {
        $class = $member->getDeclaringClass();
        $pattern = 'list<\s*([\w\\\\]+)\s*>';
        $param = '~@param\s+' . $pattern . '\s+\$' . $member->name . '\b~';
        if (
            !preg_match("~@var\\s+$pattern~", (string) $member->getDocComment(), $match)
            && !preg_match($param, (string) $class->getConstructor()?->getDocComment(), $match)
        ) {
            throw new LogicException(
                "Annotate {$member->class}::{$member->name} with /** @var list<Item> */ so Liaison knows the array element type.",
            );
        }
        $name = $match[1];
        if (str_starts_with($name, '\\') || in_array($name, ['string', 'int', 'float', 'bool'], true)) {
            return ltrim($name, '\\');
        }
        $file = $class->getFileName();
        if (!$file) {
            throw new LogicException("Cannot read the source of {$class->name}.");
        }
        [, $context] = $this->read($file);
        return (string) $context->getResolvedName(new Name($name), Stmt\Use_::TYPE_NORMAL);
    }
}
