<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use Closure;
use Kuleuven\Liaison\Runtime\Prop;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

/** @internal Required lazy values and potentially absent deferred/optional values. */
final class SelectedType
{
    /** @return array<string, mixed> */
    public static function of(Type $type, Scope $scope): array
    {
        if ($type instanceof UnionType) {
            return ['union' => array_map(static fn(Type $part): array => self::of($part, $scope), $type->getTypes())];
        }
        if ((new ObjectType(Prop::class))->isSuperTypeOf($type)->yes()) {
            $group = $type->getProperty('group', $scope)->getReadableType();
            $optional = $type->getProperty('optional', $scope)->getReadableType();
            return [
                'selected' => Schema::of($type->getTemplateType(Prop::class, 'T'), $scope),
                'optional' => !$group->isNull()->yes() || !$optional->isFalse()->yes(),
            ];
        }
        if ((new ObjectType(Closure::class))->isSuperTypeOf($type)->yes() && $type->isCallable()->yes()) {
            $returns = [];
            foreach ($type->getCallableParametersAcceptors($scope) as $acceptor) {
                foreach ($acceptor->getParameters() as $parameter) {
                    if (!$parameter->isOptional() && !$parameter->isVariadic()) {
                        return ['error' => 'a lazy prop cannot require arguments'];
                    }
                }
                $returns[] = $acceptor->getReturnType();
            }
            return Schema::of(TypeCombinator::union(...$returns), $scope);
        }
        return Schema::of($type, $scope);
    }
}
