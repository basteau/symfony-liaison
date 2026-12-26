<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use BackedEnum;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @internal HTML attributes that follow from a PHP type and its constraints, as in Symfony's form type guesser.
 *
 * Leave out a rule rather than let the browser refuse a value that Symfony accepts.
 */
final class FieldAttributes
{
    /**
     * @param list<Constraint> $constraints
     * @return array<string, bool|float|int|string>
     */
    public static function of(Type $type, bool $nullable, array $constraints): array
    {
        $kind = $type instanceof BuiltinType ? $type->getTypeIdentifier() : null;
        $attributes = match ($kind) {
            TypeIdentifier::BOOL => ['type' => 'checkbox'],
            TypeIdentifier::INT => ['type' => 'number'],
            TypeIdentifier::FLOAT => ['type' => 'number', 'step' => 'any'],
            TypeIdentifier::STRING => self::text($constraints),
            default => [],
        };
        if (self::required($type, $kind, $nullable, $constraints)) {
            $attributes['required'] = true;
        }

        return $attributes
        + match ($kind) {
            TypeIdentifier::INT, TypeIdentifier::FLOAT => NumberBounds::of($constraints, $kind === TypeIdentifier::INT),
            default => [],
        };
    }

    /** @param list<Constraint> $constraints */
    private static function required(Type $type, ?TypeIdentifier $kind, bool $nullable, array $constraints): bool
    {
        foreach ($constraints as $constraint) {
            if ($constraint instanceof Assert\NotBlank && !$constraint->allowNull) {
                return true;
            }
            if ($constraint instanceof Assert\IsTrue && $kind === TypeIdentifier::BOOL) {
                return true;
            }
            // An empty control becomes null for everything but a string.
            $nullable = $nullable && !$constraint instanceof Assert\NotNull;
        }
        if ($nullable) {
            return false;
        }
        if ($type instanceof ObjectType) {
            $class = $type->getClassName();

            return (
                !is_subclass_of($class, BackedEnum::class)
                || !in_array('', array_column($class::cases(), 'value'), true)
            );
        }

        return $kind === TypeIdentifier::INT || $kind === TypeIdentifier::FLOAT;
    }

    /**
     * @param list<Constraint> $constraints
     * @return array<string, int|string>
     */
    private static function text(array $constraints): array
    {
        $attributes = [];
        foreach ($constraints as $constraint) {
            $attributes += match (true) {
                $constraint instanceof Assert\Email => ['type' => 'email'],
                $constraint instanceof Assert\Url && !$constraint->relativeProtocol => ['type' => 'url'],
                // The browser counts UTF-16 units, which can far exceed the number of graphemes.
                $constraint instanceof Assert\Length && $constraint->countUnit !== Assert\Length::COUNT_GRAPHEMES
                    => array_filter(['minlength' => $constraint->min, 'maxlength' => $constraint->max]),
                default => [],
            };
        }

        return $attributes;
    }
}
