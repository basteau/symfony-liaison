<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use LogicException;
use PhpParser\NameContext;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use ReflectionClass;
use ReflectionMethod;

/** @internal Resolve imports once per source file, including those used in PHPDoc. */
final class Source
{
    private readonly Parser $parser;

    /** @var array<string, array{list<Stmt>, NameContext}> */
    private array $files = [];

    public function __construct()
    {
        $this->parser = (new ParserFactory())->createForHostVersion();
    }

    /** @return list<Stmt> */
    public function method(ReflectionMethod $method): array
    {
        [$nodes] = $this->read($method->getDeclaringClass());
        foreach ($nodes as $node) {
            $classes = $node instanceof Stmt\Namespace_ ? $node->stmts : [$node];
            foreach ($classes as $class) {
                if ($class instanceof Stmt\Class_ && (string) $class->namespacedName === $method->class) {
                    return $class->getMethod($method->name)?->stmts
                        ?? throw new LogicException("Define {$method->name} directly on {$method->class}.");
                }
            }
        }

        throw new LogicException("Cannot locate {$method->class}::{$method->name}.");
    }

    /** @param ReflectionClass<object> $class */
    public function resolve(ReflectionClass $class, string $name): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        [, $context] = $this->read($class);

        return (string) $context->getResolvedName(new Name($name), Stmt\Use_::TYPE_NORMAL);
    }

    /**
     * @param ReflectionClass<object> $class
     * @return array{list<Stmt>, NameContext}
     */
    private function read(ReflectionClass $class): array
    {
        $file = $class->getFileName();
        if (!$file || !is_readable($file)) {
            throw new LogicException("Cannot read the source of {$class->name}.");
        }
        if (!isset($this->files[$file])) {
            $resolver = new NameResolver();
            $nodes = $this->parser->parse((string) file_get_contents($file)) ?? [];
            $resolved = (new NodeTraverser($resolver))->traverse($nodes);
            $this->files[$file] = [$resolved, $resolver->getNameContext()];
        }

        return $this->files[$file];
    }
}
