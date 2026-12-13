<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Closure;
use LogicException;
use Symfony\Component\HttpFoundation\Request;

/** @internal Select props before running providers or invoking Serializer. */
final readonly class PageProps
{
    /**
     * @param array<string, mixed> $values
     * @param array<string, list<string>> $deferred
     */
    private function __construct(public array $values, public array $deferred) {}

    /**
     * @param array<string, mixed> $props
     * @param ?Closure(array<string, mixed>): array<string, mixed> $normalize
     */
    public static function resolve(Request $request, string $component, array $props, ?Closure $normalize = null): self
    {
        if (array_key_exists('errors', $props) || array_key_exists('liaison', $props)) {
            throw new LogicException('The page keys "errors" and "liaison" are reserved.');
        }

        $partial = $request->headers->get('X-Inertia') === 'true'
            && $request->headers->get('X-Inertia-Partial-Component') === $component;
        $only = $partial ? self::paths($request->headers->get('X-Inertia-Partial-Data')) : [];
        $except = $partial ? self::paths($request->headers->get('X-Inertia-Partial-Except')) : [];

        $deferred = [];
        foreach ($props as $key => $value) {
            if (!$value instanceof Deferred) {
                continue;
            }

            if ($partial) {
                $props[$key] = $value->provider;
            } else {
                $deferred[$value->group][] = $key;
                unset($props[$key]);
            }
        }

        $values = self::select($props, $only, $except);
        if ($normalize !== null) {
            $values = $normalize($values);
            // DTO fields and their serialized names only exist after normalization.
            if (array_any([...$only, ...$except], static fn(string $key): bool => str_contains($key, '.'))) {
                $values = self::select($values, $only, $except);
            }
        }

        return new self($values, $deferred);
    }

    /** @return list<string> */
    private static function paths(?string $header): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $header ?? '')), 'strlen'));
    }

    /**
     * @param array<array-key, mixed> $props
     * @param list<string> $only
     * @param list<string> $except
     * @return array<array-key, mixed>
     */
    private static function select(array $props, array $only, array $except, string $prefix = ''): array
    {
        foreach ($props as $name => $value) {
            $path = $prefix.$name;
            $include = !$only;
            foreach ($only as $candidate) {
                if ($candidate === $path || str_starts_with($candidate, $path.'.')) {
                    $include = true;
                    break;
                }
            }

            if (!$include || in_array($path, $except, true)) {
                unset($props[$name]);
                continue;
            }

            if ($value instanceof Closure) {
                $value = $value();
            }
            $props[$name] = is_array($value)
                ? self::select($value, in_array($path, $only, true) ? [] : $only, $except, $path.'.')
                : $value;
        }

        return $props;
    }
}
