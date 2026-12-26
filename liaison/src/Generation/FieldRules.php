<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Constraints\Sequentially;
use Symfony\Component\Validator\Mapping\CascadingStrategy;
use Symfony\Component\Validator\Mapping\ClassMetadataInterface;
use Symfony\Component\Validator\Mapping\Factory\MetadataFactoryInterface;
use Symfony\Component\Validator\Mapping\PropertyMetadataInterface;

/** @internal The constraints that Symfony always applies to a property of a mapped DTO. */
final readonly class FieldRules
{
    public function __construct(
        private MetadataFactoryInterface $metadata,
    ) {}

    /** @return list<string> Empty when the groups are only known at runtime. */
    public static function groups(mixed $declared): array
    {
        $groups = is_array($declared) ? $declared : [$declared ?? Constraint::DEFAULT_GROUP];

        return array_values(array_filter($groups, is_string(...)));
    }

    /**
     * @param class-string $class
     * @param list<string> $groups
     * @return list<Constraint>
     */
    public function constraints(string $class, string $property, array $groups): array
    {
        $constraints = [];
        foreach ($this->of($class, $property) as $rules) {
            foreach ($groups as $group) {
                array_push($constraints, ...self::flatten($rules->findConstraints($group)));
            }
        }

        return $constraints;
    }

    /**
     * Whether Symfony also validates the objects in this property.
     *
     * @param class-string $class
     */
    public function cascades(string $class, string $property): bool
    {
        return array_any(
            $this->of($class, $property),
            static fn(PropertyMetadataInterface $rules): bool => (
                $rules->getCascadingStrategy() === CascadingStrategy::CASCADE
            ),
        );
    }

    /**
     * @param class-string $class
     * @return array<PropertyMetadataInterface>
     */
    private function of(string $class, string $property): array
    {
        $metadata = $this->metadata->getMetadataFor($class);

        return $metadata instanceof ClassMetadataInterface ? $metadata->getPropertyMetadata($property) : [];
    }

    /**
     * @param array<Constraint> $constraints
     * @return list<Constraint>
     */
    private static function flatten(array $constraints): array
    {
        $flat = [];
        foreach ($constraints as $constraint) {
            // Every rule inside these two must hold. Other composites are alternatives or conditions.
            $nested = $constraint instanceof Sequentially || $constraint instanceof Compound;
            array_push($flat, ...$nested ? self::flatten($constraint->getNestedConstraints()) : [$constraint]);
        }

        return $flat;
    }
}
