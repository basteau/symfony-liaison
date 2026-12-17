<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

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

    /** Null means no mapping; false means Symfony must handle ambiguous inputs itself. */
    public static function forController(ReflectionFunctionAbstract $controller, string $method): self|false|null
    {
        $get = in_array(strtolower($method), ['get', 'head'], true);
        $input = null;
        foreach ($controller->getParameters() as $parameter) {
            $query = $parameter->getAttributes(MapQueryString::class)[0] ?? null;
            $body = $parameter->getAttributes(MapRequestPayload::class)[0] ?? null;
            if (!$query && !$body) {
                continue;
            }
            if ($input !== null || ($get ? $body : $query)) {
                return false;
            }
            $input = new self($parameter, $query?->newInstance()->key);
        }
        return $input;
    }
}
