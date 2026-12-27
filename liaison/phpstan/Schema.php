<?php

declare(strict_types=1);

namespace Basteau\Liaison\PHPStan;

use Basteau\Liaison\Runtime\Prop;
use Closure;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantFloatType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;

/** @internal JSON-safe structural types; diagnostic descriptions are never parsed. */
final class Schema
{
    /** @return array<string, mixed> */
    public static function props(Type $type, Scope $scope): array
    {
        if ($type instanceof UnionType) {
            return ['union' => array_map(static fn(Type $part): array => self::props(
                $part,
                $scope,
            ), $type->getTypes())];
        }
        $arrays = $type->getConstantArrays();
        if (!$arrays || !$type->isConstantArray()->yes()) {
            return ['error' => 'props need a statically known array shape'];
        }
        $shapes = array_map(static fn($array): array => ArraySchema::of($array, $scope, 0, true), $arrays);
        return count($shapes) === 1 ? $shapes[0] : ['union' => $shapes];
    }

    /** @return array<string, mixed> */
    public static function of(Type $type, Scope $scope, int $depth = 0): array
    {
        if ($depth > 40 || $type instanceof NeverType) {
            return ['error' => 'never has a value, or is nested too deeply'];
        }
        // An ErrorType is also a MixedType.
        if ($type instanceof ErrorType) {
            return [
                'error' => 'has a value that phpstan cannot resolve. Check that its class, method or property exists',
            ];
        }
        if ($type instanceof MixedType) {
            return ['error' => 'has no known type. Add a PHP type, or PHPDoc such as list<ProjectView>'];
        }
        $lazy = new UnionType([new ObjectType(Closure::class), new ObjectType(Prop::class)]);
        if ($lazy->isSuperTypeOf($type)->yes()) {
            return ['error' => 'contains a closure or a call such as defer(). Move it to the top level of the props'];
        }
        if ($type instanceof UnionType) {
            return ['union' => array_map(static fn(Type $part): array => self::of(
                $part,
                $scope,
                $depth + 1,
            ), $type->getTypes())];
        }
        $scalar = self::scalar($type);
        if ($scalar !== null) {
            return $scalar;
        }
        $arrays = $type->getConstantArrays();
        if ($arrays) {
            $shapes = array_map(static fn($array): array => ArraySchema::of($array, $scope, $depth + 1), $arrays);
            return count($shapes) === 1 ? $shapes[0] : ['union' => $shapes];
        }
        if ($type->isArray()->yes()) {
            return [
                'array' => self::of($type->getIterableValueType(), $scope, $depth + 1),
                'list' => $type->isList()->yes(),
                'key' => self::of($type->getIterableKeyType(), $scope, $depth + 1),
            ];
        }
        $classes = $type->getObjectClassNames();
        if (count($classes) === 1 && !$type instanceof IntersectionType && !$type->isCallable()->yes()) {
            return ['class' => $classes[0]];
        }
        return ['error' => "uses the unsupported type '" . $type->describe(VerbosityLevel::precise()) . "'"];
    }

    /** @return ?array<string, mixed> */
    private static function scalar(Type $type): ?array
    {
        if (
            $type instanceof ConstantStringType
            || $type instanceof ConstantIntegerType
            || $type instanceof ConstantFloatType
            || $type instanceof ConstantBooleanType
        ) {
            return ['literal' => $type->getValue()];
        }
        $scalar = match (true) {
            $type->isNull()->yes() => 'null',
            $type->isString()->yes() => 'string',
            $type->isInteger()->yes(), $type->isFloat()->yes() => 'number',
            $type->isBoolean()->yes() => 'boolean',
            default => null,
        };
        return $scalar === null ? null : ['scalar' => $scalar];
    }
}
