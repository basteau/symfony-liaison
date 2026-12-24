<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use Kuleuven\Liaison\SharedProps;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;

/**
 * @internal
 * @implements Collector<Node\Stmt\Return_, array<string, mixed>>
 */
final class SharedCollector implements Collector
{
    public function getNodeType(): string
    {
        return Node\Stmt\Return_::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $scope->getClassReflection();
        if (
            $class === null
            || !$class->implementsInterface(SharedProps::class)
            || $scope->getFunctionName() !== 'share'
            || $scope->isInAnonymousFunction()
        ) {
            return null;
        }
        return [
            'line' => $node->getStartLine(),
            'provider' => $class->getName(),
            'props' => $node->expr === null
                ? ['error' => 'share() must return named props']
                : Schema::props($scope->getType($node->expr), $scope),
        ];
    }
}
