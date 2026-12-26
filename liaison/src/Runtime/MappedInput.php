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
     * @param list<int> $validationStatuses HTTP wrappers used by Symfony's payload resolver.
     * @param class-string|null $dto
     * @param mixed $groups The validation groups that the DTO's mapping attribute declares.
     */
    private function __construct(
        public array $files,
        public array $query,
        public array $validationStatuses,
        public ?string $dto = null,
        public ?string $key = null,
        public bool $list = false,
        public bool $optional = false,
        public mixed $groups = null,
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
        $files = $query = $names = [];
        $statuses = [];
        foreach ($controller->getParameters() as $parameter) {
            $map = MappingAttribute::forParameter($parameter, $get);
            if ($map === null) {
                continue;
            }
            if (is_string($map)) {
                return "\$$parameter->name: $map";
            }
            if (!$map instanceof MapQueryParameter) {
                $statuses[] = $map->validationFailedStatusCode;
            }
            if ($map instanceof MapQueryParameter || $map instanceof MapUploadedFile) {
                $name = $map->name ?? $parameter->name;
                if (isset($names[$name])) {
                    return "\$$parameter->name: Use distinct input field names.";
                }
                $names[$name] = true;
                if ($map instanceof MapQueryParameter) {
                    $query[$name] = $parameter;
                } else {
                    $files[$name] = $parameter;
                }
            } elseif ($dto !== null) {
                return "\$$parameter->name: Map only one input DTO.";
            } else {
                $dto = [$parameter, $map];
            }
        }

        if ($dto === null) {
            return $names ? new self($files, $query, $statuses) : null;
        }
        if ($get && $query !== []) {
            return "\${$dto[0]->name}: Use either MapQueryString or MapQueryParameter, not both.";
        }

        return self::mappedDto($dto[0], $dto[1], $files, $query, $statuses);
    }

    /**
     * @param array<string, ReflectionParameter> $files
     * @param array<string, ReflectionParameter> $query
     * @param list<int> $statuses
     */
    private static function mappedDto(
        ReflectionParameter $parameter,
        MapRequestPayload|MapQueryString $map,
        array $files,
        array $query,
        array $statuses,
    ): self|string {
        $type = $parameter->getType();
        $class = $type instanceof ReflectionNamedType ? $type->getName() : '';
        $list = $class === 'array';
        $key = null;
        if ($map instanceof MapRequestPayload) {
            if (MappingAttribute::optional($parameter)) {
                return "\$$parameter->name: Require the payload argument and make individual properties optional.";
            }
            $formats = $files ? ['form', 'json'] : ['json'];
            foreach ($formats as $format) {
                if ($map->acceptFormat && !in_array($format, (array) $map->acceptFormat, true)) {
                    return "\$$parameter->name: MapRequestPayload must accept '$format'.";
                }
            }
            if ($list !== ($map->type !== null)) {
                return "\$$parameter->name: Use MapRequestPayload(type: Item::class) with an array.";
            }
            $class = $map->type ?? $class;
        } else {
            $key = $map->key;
        }
        if ($parameter->isVariadic() || !class_exists($class) || !(new ReflectionClass($class))->isInstantiable()) {
            return "\$$parameter->name: Use a concrete input DTO.";
        }

        return new self(
            $files,
            $query,
            $statuses,
            $class,
            $key,
            $list,
            !($map->mapWhenEmpty ?? false) && MappingAttribute::optional($parameter),
            $map->validationGroups,
        );
    }
}
