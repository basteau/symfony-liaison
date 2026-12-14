<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use LogicException;
use ReflectionFunctionAbstract;
use ReflectionParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;

/** @internal The same input shape drives generated requests and field error paths. */
final readonly class MappedInput
{
    private function __construct(
        public ReflectionParameter $parameter,
        public ?string $key,
    ) {}

    public static function forController(ReflectionFunctionAbstract $controller, string $method): ?self
    {
        $attribute = strtolower($method) === 'get' ? MapQueryString::class : MapRequestPayload::class;
        $input = null;
        foreach ($controller->getParameters() as $parameter) {
            $mapping = $parameter->getAttributes($attribute)[0] ?? null;
            if (!$mapping) {
                continue;
            }
            if ($input !== null) {
                throw new LogicException("Use one mapped input DTO for {$controller->name}.");
            }

            $key = $attribute === MapQueryString::class ? $mapping->newInstance()->key : null;
            $input = new self($parameter, $key);
        }

        return $input;
    }
}
