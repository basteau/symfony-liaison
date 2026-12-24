<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use Kuleuven\Liaison\Liaison;
use Kuleuven\Liaison\Runtime\Prop;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectShapeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/** @internal Carry selection semantics alongside Prop<T>, including through local variables. */
final class PropReturnType implements DynamicMethodReturnTypeExtension
{
    public function getClass(): string
    {
        return Liaison::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return in_array($methodReflection->getName(), ['defer', 'optional', 'merge', 'scroll'], true);
    }

    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $provider = self::argument($methodCall, 0, 'provider');
        if ($provider === null) {
            return null;
        }
        $type = $scope->getType($provider);
        $wrapped = (new ObjectType(Prop::class))->isSuperTypeOf($type)->yes();
        if ($wrapped) {
            // merge() preserves deferred/optional selection of its provider.
            return $type;
        }
        if (!$type->isCallable()->yes()) {
            return null;
        }
        $returns = [];
        foreach ($type->getCallableParametersAcceptors($scope) as $acceptor) {
            $returns[] = $acceptor->getReturnType();
        }
        $method = $methodReflection->getName();
        $group = self::argument($methodCall, 1, 'group');

        return TypeCombinator::intersect(
            new GenericObjectType(Prop::class, [TypeCombinator::union(...$returns)]),
            new ObjectShapeType([
                'group' => $method === 'defer'
                    ? ($group === null ? new ConstantStringType('default') : $scope->getType($group))
                    : new NullType(),
                'optional' => new ConstantBooleanType($method === 'optional'),
            ], []),
        );
    }

    public static function argument(MethodCall $call, int $position, string $name): ?Expr
    {
        foreach ($call->getArgs() as $index => $argument) {
            if ($argument->unpack) {
                return null;
            }
            if ($argument->name?->toString() === $name || $argument->name === null && $index === $position) {
                return $argument->value;
            }
        }
        return null;
    }
}
