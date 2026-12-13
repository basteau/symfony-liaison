<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Closure;
use Kuleuven\Liaison\SharedProps;
use LogicException;
use Symfony\Component\HttpFoundation\Request;

/** @internal Select props before running providers or invoking Serializer. */
final readonly class PageProps
{
    /**
     * @param array<string, mixed> $values
     * @param array<string, list<string>> $deferred
     * @param list<string> $sharedKeys
     */
    private function __construct(
        public array $values,
        public array $deferred,
        public array $sharedKeys,
        public bool $partial,
    ) {}

    /**
     * @param array<string, mixed> $props
     * @param ?Closure(array<string, mixed>): array<string, mixed> $normalize
     * @param iterable<SharedProps> $providers
     */
    public static function resolve(
        Request $request,
        string $component,
        array $props,
        ?Closure $normalize = null,
        iterable $providers = [],
    ): self {
        $sharedKeys = [];
        foreach ($providers as $provider) {
            foreach ($provider->share($request) as $key => $value) {
                if (array_key_exists($key, $props)) {
                    throw new LogicException(
                        "Page '$component' defines '$key' twice. Rename the prop in render() or " . $provider::class . '::share().',
                    );
                }
                $sharedKeys[] = $key;
                $props[$key] = $value;
            }
        }

        $partial = $request->headers->get('X-Inertia') === 'true'
            && $request->headers->get('X-Inertia-Partial-Component') === $component;
        $only = $partial ? self::paths($request->headers->get('X-Inertia-Partial-Data')) : [];
        $except = $partial ? self::paths($request->headers->get('X-Inertia-Partial-Except')) : [];

        $deferred = [];
        foreach ($props as $key => $value) {
            if (!is_string($key) || trim($key) === '') {
                throw new LogicException(
                    "Page '$component' needs named props. Pass an associative array such as ['project' => \$project] to render().",
                );
            }
            if ($key === 'errors' || $key === 'liaison') {
                throw new LogicException("Page '$component' uses the reserved prop '$key'. Rename it in render() and defineProps().");
            }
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

        return new self($values, $deferred, $sharedKeys, $partial);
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
