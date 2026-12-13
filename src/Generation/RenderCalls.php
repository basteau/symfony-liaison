<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\Liaison;
use LogicException;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/**
 * @internal Inspect literal Liaison::render() calls without loading controller services.
 * @phpstan-type Shape array<string, array{type: string, optional: bool}>
 */
final class RenderCalls
{
    /** @var array<string, Shape> */
    private array $pages = [];

    public function __construct(
        private readonly Source $source,
        private readonly TypeScript $types,
    ) {}

    public function collect(ReflectionMethod $method): void
    {
        $calls = (new NodeFinder())->findInstanceOf($this->source->method($method), Expr\MethodCall::class);
        foreach ($calls as $call) {
            if (!$this->isLiaison($method, $call, 'render')) {
                continue;
            }

            try {
                $component = self::argument($call, 'component', 0);
                if (!$component instanceof Scalar\String_) {
                    throw new LogicException('Use a literal page name.');
                }
                $props = self::argument($call, 'props', 1);
                $this->merge($component->value, $this->shape($method, $props));
            } catch (LogicException $exception) {
                throw new LogicException(
                    "{$method->getFileName()}:{$call->getStartLine()} {$exception->getMessage()}",
                    previous: $exception,
                );
            }
        }
    }

    public function export(): void
    {
        foreach ($this->pages as $component => $shape) {
            $fields = [];
            foreach ($shape as $key => $field) {
                $fields[] = TypeScript::field($key, $field['type'], $field['optional']);
            }
            $this->types->declare(TypeScript::identifier($component) . 'Props', $component, $fields);
        }
    }

    /** @param Shape $shape */
    private function merge(string $component, array $shape): void
    {
        if (isset($this->pages[$component])) {
            $previous = $this->pages[$component];
            foreach ($previous + $shape as $name => $field) {
                if (!isset($previous[$name], $shape[$name])) {
                    $shape[$name] = ['type' => $field['type'], 'optional' => true];
                } elseif ($field['type'] !== $shape[$name]['type']) {
                    throw new LogicException("Incompatible values for $component prop '$name'.");
                } elseif ($field['optional']) {
                    $shape[$name]['optional'] = true;
                }
            }
        }

        $this->pages[$component] = $shape;
    }

    /** @return Shape */
    private function shape(ReflectionMethod $method, ?Expr $props): array
    {
        if ($props === null) {
            return [];
        }
        if (!$props instanceof Expr\Array_) {
            throw new LogicException('Pass a literal props array with named fields.');
        }

        $shape = [];
        foreach ($props->items as $item) {
            if (!$item?->key instanceof Scalar\String_) {
                throw new LogicException('Use a literal string for each prop key.');
            }

            $key = $item->key->value;
            if (in_array($key, ['errors', 'liaison'], true)) {
                throw new LogicException("The prop '$key' is reserved.");
            }
            $expr = $item->value;
            $optional = $expr instanceof Expr\MethodCall && $this->isLiaison($method, $expr, 'defer');
            if ($optional) {
                $expr = self::argument($expr, 'provider', 0);
            }
            $type = $this->infer($method, $expr)
                ?? throw new LogicException("Give prop '$key' a typed value or a service method with a declared return type.");
            $shape[$key] = ['type' => $type, 'optional' => $optional];
        }

        return $shape;
    }

    private function infer(ReflectionMethod $method, ?Expr $expr): ?string
    {
        if ($expr instanceof Expr\ArrowFunction || $expr instanceof Expr\Closure) {
            $type = $expr->returnType;
            if ($type instanceof Name || ($type instanceof Identifier && $type->name !== 'array')) {
                return $this->types->named((string) $type);
            }

            return $expr instanceof Expr\ArrowFunction ? $this->infer($method, $expr->expr) : null;
        }
        if ($expr instanceof Expr\MethodCall && $expr->name instanceof Identifier) {
            $class = $this->receiver($method, $expr->var);
            if ($class && method_exists($class, $expr->name->name)) {
                return $this->types->reflected(new ReflectionMethod($class, $expr->name->name));
            }
        }
        if ($expr instanceof Expr\Variable || $expr instanceof Expr\PropertyFetch) {
            $member = $this->member($method, $expr);

            return $member ? $this->types->reflected($member) : null;
        }

        return match (true) {
            $expr instanceof Scalar\String_ => 'string',
            $expr instanceof Scalar\Int_, $expr instanceof Scalar\Float_ => 'number',
            $expr instanceof Expr\New_ && $expr->class instanceof Name => $this->types->named((string) $expr->class),
            $expr instanceof Expr\ConstFetch => match (strtolower((string) $expr->name)) {
                'true', 'false' => 'boolean',
                'null' => 'null',
                default => null,
            },
            default => null,
        };
    }

    private function isLiaison(ReflectionMethod $method, Expr\MethodCall $call, string $name): bool
    {
        return $call->name instanceof Identifier && $call->name->name === $name
            && $this->receiver($method, $call->var) === Liaison::class;
    }

    private static function argument(Expr\MethodCall $call, string $name, int $position): ?Expr
    {
        foreach ($call->getArgs() as $index => $argument) {
            if ($argument->name ? $argument->name->name === $name : $index === $position) {
                return $argument->value;
            }
        }

        return null;
    }

    private function receiver(ReflectionMethod $method, Expr $expr): ?string
    {
        if ($expr instanceof Expr\Variable && $expr->name === 'this') {
            return $method->class;
        }
        $type = $this->member($method, $expr)?->getType();

        return $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
    }

    private function member(ReflectionMethod $method, Expr $expr): ReflectionProperty|ReflectionParameter|null
    {
        if ($expr instanceof Expr\Variable) {
            foreach ($method->getParameters() as $parameter) {
                if ($parameter->name === $expr->name) {
                    return $parameter;
                }
            }
        }
        if ($expr instanceof Expr\PropertyFetch && $expr->name instanceof Identifier) {
            $class = $this->receiver($method, $expr->var);
            if ($class && property_exists($class, $expr->name->name)) {
                return new ReflectionProperty($class, $expr->name->name);
            }
        }

        return null;
    }
}
