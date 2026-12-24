<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use Kuleuven\Liaison\Liaison;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\ObjectType;

/**
 * @internal
 * @implements Collector<Node\Expr\MethodCall, array<string, mixed>>
 */
final class RenderCollector implements Collector
{
    public function getNodeType(): string
    {
        return Node\Expr\MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        if (
            !$node->name instanceof Node\Identifier
            || $node->name->toString() !== 'render'
            || $node->isFirstClassCallable()
            || !(new ObjectType(Liaison::class))->isSuperTypeOf($scope->getType($node->var))->yes()
        ) {
            return null;
        }
        $name = PropReturnType::argument($node, 0, 'component');
        $names = $name === null ? [] : $scope->getType($name)->getConstantStrings();
        $literal = $name !== null && count($names) === 1 && $scope->getType($name)->isConstantValue()->yes();
        $props = PropReturnType::argument($node, 1, 'props');
        $unpacked = array_filter($node->getArgs(), static fn(Node\Arg $arg): bool => $arg->unpack);

        return [
            'line' => $node->getStartLine(),
            'class' => $scope->getClassReflection()?->getName(),
            'method' => $scope->getFunctionName(),
            'name' => $literal && !$unpacked ? $names[0]->getValue() : null,
            'props' => Schema::props($props === null ? new ConstantArrayType([], []) : $scope->getType($props), $scope),
        ];
    }
}
