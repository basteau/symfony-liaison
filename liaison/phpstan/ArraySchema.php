<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantArrayType;

/** @internal Preserve optional keys and unwrap only top-level runtime prop providers. */
final class ArraySchema
{
    /** @return array<string, mixed> */
    public static function of(ConstantArrayType $array, Scope $scope, int $depth, bool $top = false): array
    {
        if (!$array->isSealed()) {
            return ['error' => 'unsealed array shapes have dynamic keys'];
        }
        $fields = [];
        foreach ($array->getKeyTypes() as $index => $key) {
            $value = $array->getValueTypes()[$index];
            $fields[] = [
                'key' => $key->getValue(),
                'optional' => $array->isOptionalKey($index),
                'value' => $top ? SelectedType::of($value, $scope) : Schema::of($value, $scope, $depth),
            ];
        }
        return ['shape' => $fields];
    }
}
