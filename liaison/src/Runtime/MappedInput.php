<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\TypeInfo\Type;

/** @internal The same input shape drives generated requests and field error paths. */
final readonly class MappedInput
{
    /**
     * @param array<string, ReflectionParameter> $files Uploads by form field.
     * @param array<string, ReflectionParameter> $query Scalars by query key.
     * @param class-string|null $dto
     */
    private function __construct(
        public array $files,
        public array $query,
        public ?string $dto = null,
        public ?string $key = null,
        public bool $list = false,
        public bool $optional = false,
    ) {}

    /** Retain the declared DTO shape even when deserialization could not construct it. */
    public function type(): ?Type
    {
        if ($this->dto === null) {
            return null;
        }
        $type = Type::object($this->dto);

        return $this->list ? Type::list($type) : $type;
    }

    /** Null means no mapping; a diagnostic leaves resolution entirely to Symfony. */
    public static function forController(ReflectionFunctionAbstract $controller, string $method): self|string|null
    {
        $get = in_array(strtolower($method), ['get', 'head'], true);
        $dto = null;
        $fields = [];
        foreach ($controller->getParameters() as $parameter) {
            $map = MappingAttribute::forParameter($parameter, $get);
            if ($map === null) {
                continue;
            }
            if (is_string($map)) {
                return $map;
            }
            if ($map instanceof MapQueryParameter || $map instanceof MapUploadedFile) {
                $name = $map->name ?? $parameter->name;
                if (isset($fields[$name])) {
                    return 'Use distinct input field names.';
                }
                $fields[$name] = $parameter;
            } elseif ($dto !== null) {
                return 'Map only one input DTO.';
            } else {
                $dto = [$parameter, $map];
            }
        }

        if ($dto === null) {
            if (!$fields) {
                return null;
            }
            return $get ? new self([], $fields) : new self($fields, []);
        }
        if ($get && $fields !== []) {
            return 'Use either MapQueryString or MapQueryParameter, not both.';
        }

        return self::mappedDto($dto[0], $dto[1], $fields);
    }

    /** @param array<string, ReflectionParameter> $files */
    private static function mappedDto(
        ReflectionParameter $parameter,
        MapRequestPayload|MapQueryString $map,
        array $files,
    ): self|string {
        $type = $parameter->getType();
        $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
        $list = $class === 'array';
        $key = null;
        if ($map instanceof MapRequestPayload) {
            $format = $files ? 'form' : 'json';
            if ($map->acceptFormat && !in_array($format, (array) $map->acceptFormat, true)) {
                return "MapRequestPayload must accept '$format'.";
            }
            if ($list !== ($map->type !== null)) {
                return 'Use MapRequestPayload(type: Item::class) with an array.';
            }
            $class = $map->type ?? $class;
        } else {
            $key = $map->key;
        }
        if ($parameter->isVariadic() || !class_exists($class) || !(new ReflectionClass($class))->isInstantiable()) {
            return "Give \$$parameter->name a concrete input DTO.";
        }

        return new self(
            $files,
            [],
            $class,
            $key,
            $list,
            !($map->mapWhenEmpty ?? false) && ($parameter->allowsNull() || $parameter->isDefaultValueAvailable()),
        );
    }
}
