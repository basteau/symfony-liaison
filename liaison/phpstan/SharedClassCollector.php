<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use Kuleuven\Liaison\SharedProps;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;

/**
 * @internal
 * @implements Collector<InClassNode, array<string, mixed>>
 */
final class SharedClassCollector implements Collector
{
    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();
        if ($class->isAbstract() || $class->isInterface() || !$class->implementsInterface(SharedProps::class)) {
            return null;
        }
        $share = $class->getNativeMethod('share');
        return [
            'line' => $node->getStartLine(),
            'provider' => $class->getName(),
            'declaration' => $share->getDeclaringClass()->getName(),
            // An inherited provider outside the configured source roots needs a shaped return
            // annotation. Never silently omit it or execute it to discover its props.
            'props' => Schema::props($share->getVariants()[0]->getReturnType(), $scope),
        ];
    }
}
