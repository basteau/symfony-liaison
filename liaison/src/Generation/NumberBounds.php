<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/** @internal The min and max attributes of a number input. */
final class NumberBounds
{
    /**
     * @param list<Constraint> $constraints
     * @return array<string, float|int>
     */
    public static function of(array $constraints, bool $integer): array
    {
        $low = $high = [];
        foreach ($constraints as $constraint) {
            $min = match (true) {
                $constraint instanceof Assert\Range => $constraint->min,
                $constraint instanceof Assert\GreaterThanOrEqual => $constraint->value,
                $constraint instanceof Assert\GreaterThan => self::next($constraint->value, 1, $integer),
                default => null,
            };
            $max = match (true) {
                $constraint instanceof Assert\Range => $constraint->max,
                $constraint instanceof Assert\LessThanOrEqual => $constraint->value,
                $constraint instanceof Assert\LessThan => self::next($constraint->value, -1, $integer),
                default => null,
            };
            // A bound can also be a date or another property.
            if (is_int($min) || is_float($min)) {
                $low[] = $min;
            }
            if (is_int($max) || is_float($max)) {
                $high[] = $max;
            }
        }

        return ($low ? ['min' => max($low)] : []) + ($high ? ['max' => min($high)] : []);
    }

    /** HTML has no exclusive bound, but the next integer is exact. */
    private static function next(mixed $value, int $step, bool $integer): ?int
    {
        return $integer && is_int($value) ? $value + $step : null;
    }
}
