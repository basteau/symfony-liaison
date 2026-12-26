<?php

declare(strict_types=1);

namespace Basteau\Liaison\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;

/**
 * @internal The messages that a page receives: addFlash('liaison', …) or the same type added to the flash bag.
 * @implements Collector<Node\Expr\MethodCall, array<string, mixed>>
 */
final class FlashCollector implements Collector
{
    public function getNodeType(): string
    {
        return Node\Expr\MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $method = $node->name instanceof Node\Identifier ? $node->name->toString() : '';
        if (!in_array($method, ['addFlash', 'add'], true) || $node->isFirstClassCallable()) {
            return null;
        }
        $type = PropReturnType::argument($node, 0, 'type');
        $names = $type === null ? [] : $scope->getType($type)->getConstantStrings();
        if (
            count($names) !== 1
            || $names[0]->getValue() !== 'liaison'
            || $method === 'add'
            && !(new ObjectType(FlashBagInterface::class))->isSuperTypeOf($scope->getType($node->var))->yes()
        ) {
            return null;
        }
        $message = PropReturnType::argument($node, 1, 'message');
        $message = $message === null ? new MixedType() : $scope->getType($message);
        $parts = array_map(
            static fn(Type $part): array => Schema::props(self::named($part), $scope),
            $message instanceof UnionType ? $message->getTypes() : [$message],
        );

        return [
            'line' => $node->getStartLine(),
            'props' => count($parts) === 1 ? $parts[0] : ['union' => $parts],
        ];
    }

    /** PageSession sends a message that isn't an array under the key "message". */
    private static function named(Type $type): Type
    {
        if (!$type->isArray()->no()) {
            return $type;
        }
        $named = ConstantArrayTypeBuilder::createEmpty();
        $named->setOffsetValueType(new ConstantStringType('message'), $type);

        return $named->getArray();
    }
}
