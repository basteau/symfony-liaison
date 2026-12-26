<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;

/** @internal Describe the kind and the source of each prop for the Inertia devtools. */
final class DevToolsProps
{
    /** @return array<string, array<string, mixed>> Metadata of each prop in this response. */
    public static function describe(Request $request, PageProps $selected): array
    {
        $deferred = $request->headers->has('X-Inertia-Devtools-Deferred');
        $reset = explode(',', $request->headers->get('X-Inertia-Reset') ?? '');
        $prepend = $request->headers->get('X-Inertia-Infinite-Scroll-Merge-Intent') === 'prepend';
        $props = ['errors' => ['inertiaType' => 'always', 'shared' => true], 'liaison' => ['shared' => true]];
        foreach (array_keys($selected->values + $selected->failures) as $key) {
            $value = $selected->definitions[$key];
            $prop = $value instanceof Prop ? $value : null;
            $provider = $prop->provider ?? $value;
            $source = $provider instanceof Closure ? DevToolsEntry::source(new ReflectionFunction($provider)) : null;
            $shared = $selected->shared[$key] ?? null;
            if ($shared !== null) {
                $source ??= DevToolsEntry::source(new ReflectionMethod($shared, 'share'));
            }
            $props[$key] = array_filter([
                'shared' => $shared !== null,
                'inertiaType' => match (true) {
                    $prop === null => null,
                    $prop->scroll !== null => 'scroll',
                    // A manual reload of a deferred prop is an ordinary partial reload.
                    $prop->group !== null => $deferred ? 'defer' : null,
                    $prop->optional => 'optional',
                    default => 'merge',
                },
                'deferGroup' => $deferred ? $prop?->group : null,
                'mergeDirection' => match (true) {
                    !$prop?->merge => null,
                    $prop->scroll !== null && $prepend => 'prepend',
                    default => 'append',
                },
                'deepMerge' => $prop?->matchOn !== null,
                'reset' => in_array($key, $reset, true),
                'rescued' => isset($selected->failures[$key]),
                $shared === null ? 'renderSource' : 'shareSource' => $source,
            ]);
        }

        return $props;
    }
}
