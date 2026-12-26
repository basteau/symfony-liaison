<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\Validator\Constraints\GroupSequence;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @internal Symfony skips every constraint when one property can't be mapped, such as a number that is still empty.
 * Check the requested properties by themselves, so that they are never reported as valid by mistake.
 */
final readonly class FieldCheck
{
    public function __construct(
        private DenormalizerInterface $serializer,
        private ValidatorInterface $validator,
        private ?NameConverterInterface $names = null,
    ) {}

    /**
     * @param list<string> $only
     * @param array<string, list<string>> $found The messages of Symfony's own check.
     * @return array<string, non-empty-list<string>>
     */
    public function messages(
        Request $request,
        MappedInput $input,
        MapRequestPayload $map,
        array $only,
        array $found,
    ): array {
        // Groups that a closure or expression picks need the complete input.
        $groups = $input->groups;
        if (
            !$found
            || $groups !== null && !is_string($groups) && !is_array($groups) && !$groups instanceof GroupSequence
        ) {
            return [];
        }
        /** @var string|GroupSequence|array<string|GroupSequence>|null $groups */
        $messages = [];
        $data = RequestBody::fields($request) ?? $request->getPayload()->all();
        foreach ($only as $field) {
            if (array_any(array_keys($found), static fn($path): bool => str_starts_with("$path.", "$field."))) {
                continue;
            }
            $target = $this->locate($input->type(), $field, $data);
            if ($target !== null) {
                [$class, $property, $key, $value] = $target;
                $html = RequestBody::html($request, $data);
                $value = $this->convert($class, $property, [$key => $value], $html, $map->serializationContext);
                $messages += $value === [] ? [] : $this->violations($class, $property, $value[0], $groups, $field);
            }
        }

        return $messages;
    }

    /** @return array{class-string, string, string, mixed}|null The class, property, wire key and value of a field. */
    private function locate(?Type $type, string $field, mixed $value): ?array
    {
        $docs = new PhpDocExtractor();
        $reflection = new ReflectionExtractor();
        $target = null;
        foreach (explode('.', $field) as $segment) {
            if ($type instanceof NullableType) {
                $type = $type->getWrappedType();
            }
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }
            $value = $value[$segment];
            $target = null;
            if ($type instanceof ObjectType) {
                /** @var class-string $class */
                $class = $type->getClassName();
                $property = $this->names?->denormalize($segment, $class, 'json') ?? $segment;
                if (!property_exists($class, $property)) {
                    return null;
                }
                $target = [$class, $property, $segment, $value];
                $type = $docs->getType($class, $property) ?? $reflection->getType($class, $property);
            } else {
                $type = $type instanceof CollectionType ? $type->getCollectionValueType() : null;
            }
        }

        return $target;
    }

    /**
     * Let Symfony convert the value, so that a constraint sees what it sees on submit.
     *
     * @param class-string $class
     * @param array<string, mixed> $context
     * @return array{}|array{mixed} Empty when the value can't be converted.
     */
    private function convert(string $class, string $property, array $data, bool $html, array $context): array
    {
        // Symfony doesn't report a null that the property allows.
        $converted = reset($data) === null ? [null] : [];
        $context[AbstractNormalizer::CALLBACKS] = [
            // Nested properties of the same name come first, so the last call holds the value.
            $property => static function (mixed $value) use (&$converted): mixed {
                $converted = [$value];

                return $value;
            },
        ];
        $context += ['collect_denormalization_errors' => true, AbstractNormalizer::FILTER_BOOL => $html];
        try {
            $this->serializer->denormalize($data, $class, $html ? CsvEncoder::FORMAT : 'json', $context);
        } catch (ExceptionInterface) {
            // The other properties are missing here, which says nothing about this one.
        }

        return $converted;
    }

    /**
     * @param class-string $class
     * @param string|GroupSequence|array<string|GroupSequence>|null $groups
     * @return array<string, non-empty-list<string>>
     */
    private function violations(
        string $class,
        string $property,
        mixed $value,
        string|GroupSequence|array|null $groups,
        string $field,
    ): array {
        try {
            // Without an object, Symfony leaves the property itself out of the path.
            $context = $this->validator->startContext()->atPath($property);
            $violations = $context->validatePropertyValue($class, $property, $value, $groups)->getViolations();
        } catch (RuntimeException) {
            // An expression that reads other properties can only be checked on submit.
            return [];
        }
        $dot = strrpos($field, '.');
        $parent = $dot === false ? '' : substr($field, 0, $dot + 1);
        $messages = [];
        foreach ($violations as $violation) {
            $path = ValidationErrors::field($violation->getPropertyPath(), null, $this->names, Type::object($class));
            $messages[$parent . $path][] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
