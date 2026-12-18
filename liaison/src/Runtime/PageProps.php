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
     * @param array<string, array<string, mixed>> $live
     * @param list<string> $sharedKeys
     */
    private function __construct(
        public array $values,
        public array $deferred,
        public array $live,
        public array $sharedKeys,
        public bool $partial,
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
        $sharedKeys = [];
        foreach ($providers as $provider) {
            foreach ($provider->share($request) as $key => $value) {
                if (array_key_exists($key, $props)) {
                    throw new LogicException(
                        "Page '$component' defines '$key' twice. Rename the prop in render() or "
                        . $provider::class
                        . '::share().',
                    );
                }
                $sharedKeys[] = $key;
                $props[$key] = $value;
            }
        }

        $selection = new PartialSelection($request, $component);
        $partial = $selection->partial;
        $deferred = $live = [];
        foreach ($props as $key => $value) {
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
            if ($value instanceof Live) {
                $live[$key] = $value->metadata();
                $props[$key] = $value = $value->provider;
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

        /** @var array<string, mixed> $props All top-level keys were validated above. */
        $values = $selection->apply($props, $normalize);

        // Inertia merges listener metadata on partial reloads.
        return new self(
            $values,
            $deferred,
            $partial ? array_intersect_key($live, $values) : $live,
            $sharedKeys,
            $partial,
        );
    }

    public function acceptsErrors(Request $request, mixed $selection): bool
    {
        if ($request->headers->get('X-Inertia') !== 'true') {
            return true;
        }
        return $this->partial
            ? $selection === self::selection($request)
            : ($selection['bag'] ?? null) === $request->headers->get('X-Inertia-Error-Bag');
    }

    /** @return array<string, ?string> */
    public static function selection(Request $request): array
    {
        return [
            'component' => $request->headers->get('X-Inertia-Partial-Component'),
            'only' => $request->headers->get('X-Inertia-Partial-Data'),
            'except' => $request->headers->get('X-Inertia-Partial-Except'),
            'bag' => $request->headers->get('X-Inertia-Error-Bag'),
        ];
    }
}
