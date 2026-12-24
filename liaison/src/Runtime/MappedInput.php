<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use ReflectionFunctionAbstract;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\TypeInfo\Exception\ExceptionInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;

/** @internal The same input shape drives generated requests and field error paths. */
final readonly class MappedInput
{
    /** @param array<string, ReflectionParameter> $files Uploads by form field. */
    private function __construct(
        public ?ReflectionParameter $parameter,
        public ?string $key,
        public array $files,
    ) {}

    /** Retain the declared DTO shape even when deserialization could not construct it. */
    public function type(): ?Type
    {
        if ($this->parameter === null) {
            return null;
        }
        $payload = $this->parameter->getAttributes(MapRequestPayload::class)[0] ?? null;
        $item = $payload?->newInstance()->type;
        try {
            $resolver = TypeResolver::create();
            $native = $this->parameter->getType();
            if (
                $item !== null
                && (
                    $this->parameter->isVariadic()
                    || $native instanceof ReflectionNamedType
                    && $native->getName() === 'array'
                )
            ) {
                return Type::list($resolver->resolve($item));
            }
            $type = $resolver->resolve($this->parameter);

            return $this->parameter->isVariadic() ? Type::list($type) : $type;
        } catch (ExceptionInterface) {
            return null;
        }
    }

    /** Null means no mapping; false means Symfony must handle ambiguous inputs itself. */
    public static function forController(ReflectionFunctionAbstract $controller, string $method): self|false|null
    {
        $get = in_array(strtolower($method), ['get', 'head'], true);
        $mapped = $key = null;
        $files = [];
        foreach ($controller->getParameters() as $parameter) {
            $query = $parameter->getAttributes(MapQueryString::class)[0] ?? null;
            $body = $parameter->getAttributes(MapRequestPayload::class)[0] ?? null;
            $file = $parameter->getAttributes(MapUploadedFile::class)[0] ?? null;
            if ($get ? $body || $file : $query) {
                return false;
            }
            if ($file) {
                $files[$file->newInstance()->name ?? $parameter->name] = $parameter;
            } elseif ($query || $body) {
                if ($mapped !== null) {
                    return false;
                }
                $mapped = $parameter;
                $key = $query?->newInstance()->key;
            }
        }

        return $mapped || $files ? new self($mapped, $key, $files) : null;
    }
}
