<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Basteau\Liaison\SharedProps;
use Closure;
use LogicException;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/** @internal Select props before running providers or invoking Serializer. */
final readonly class PageProps
{
    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $metadata Fields of the Inertia page object that describe the props.
     * @param array<string, class-string<SharedProps>> $shared The provider of each shared prop.
     * @param array<string, Throwable> $failures Deferred props that could not load.
     * @param array<array-key, mixed> $definitions Every prop as passed to render() or returned by share().
     */
    private function __construct(
        public array $values,
        public array $metadata,
        public array $shared,
        public bool $partial,
        public array $failures,
        public array $definitions,
    ) {}

    /**
     * @param array<array-key, mixed> $props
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
        $shared = [];
        foreach ($providers as $provider) {
            foreach ($provider->share($request) as $key => $value) {
                if (array_key_exists($key, $props)) {
                    throw new LogicException(
                        "Page '$component' defines '$key' twice. Rename the prop in render() or "
                        . $provider::class
                        . '::share().',
                    );
                }
                $shared[$key] = $provider::class;
                $props[$key] = $value;
            }
        }

        $definitions = $props;
        $selection = new PartialSelection($request, $component);
        $deferred = $special = $failures = [];
        foreach ($props as $key => $value) {
            $key = self::name($key, $component);
            if (!$value instanceof Prop) {
                continue;
            }

            $special[$key] = $value;
            $props[$key] = $value->provider;
            if ($value->optional && !$selection->names($key)) {
                unset($props[$key]);
            } elseif ($value->group !== null && !$selection->partial) {
                $deferred[$value->group][] = $key;
                unset($props[$key]);
            } elseif ($value->group !== null) {
                // One broken panel must not fail the others in its group.
                $props[$key] = static function () use ($key, $value, &$failures): mixed {
                    try {
                        return ($value->provider)();
                    } catch (Throwable $failure) {
                        $failures[$key] = $failure;

                        return null;
                    }
                };
            }
        }

        /** @var array<string, mixed> $props All top-level keys were validated above. */
        $values = array_diff_key($selection->apply($props, $normalize), $failures);

        return new self(
            $values,
            array_filter([
                'deferredProps' => $deferred,
                'rescuedProps' => array_keys($failures),
                ...self::merging($request, array_intersect_key($special, $values), $selection->partial),
            ]),
            $shared,
            $selection->partial,
            $failures,
            $definitions,
        );
    }

    private static function name(int|string $key, string $component): string
    {
        if (!is_string($key) || trim($key) === '') {
            throw new LogicException(
                "Page '$component' needs named props. Pass an associative array such as ['project' => \$project] to render().",
            );
        }
        if ($key === 'errors' || $key === 'liaison') {
            throw new LogicException(
                "Page '$component' uses the reserved prop '$key'. Rename it in render() and defineProps().",
            );
        }

        return $key;
    }

    /**
     * @param array<string, Prop<mixed>> $props
     * @return array<string, mixed>
     */
    private static function merging(Request $request, array $props, bool $partial): array
    {
        $reset = explode(',', $request->headers->get('X-Inertia-Reset') ?? '');
        $prepend = $request->headers->get('X-Inertia-Infinite-Scroll-Merge-Intent') === 'prepend';
        $metadata = [];
        foreach ($props as $key => $prop) {
            $isReset = in_array($key, $reset, true);
            if ($prop->scroll !== null) {
                $metadata['scrollProps'][$key] = [...$prop->scroll, 'reset' => $isReset];
            }
            // A full visit replaces every prop, so only partial reloads can merge.
            if (!$prop->merge || $isReset || !$partial) {
                continue;
            }
            $metadata[$prop->scroll !== null && $prepend ? 'prependProps' : 'mergeProps'][] = $key;
            if ($prop->matchOn !== null) {
                $metadata['matchPropsOn'][] = "$key.$prop->matchOn";
            }
        }

        return $metadata;
    }
}
