<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Closure;
use LogicException;
use Symfony\Component\HttpFoundation\Request;

/** @internal Filter before evaluating lazy props, then again for serialized DTO fields. */
final readonly class PartialSelection
{
    public bool $partial;
    /** @var list<string> */
    private array $only;
    /** @var list<string> */
    private array $except;

    public function __construct(Request $request, string $component)
    {
        $this->partial =
            $request->headers->get('X-Inertia') === 'true'
            && $request->headers->get('X-Inertia-Partial-Component') === $component;
        $this->only = $this->partial ? self::paths($request->headers->get('X-Inertia-Partial-Data')) : [];
        $this->except = $this->partial ? self::paths($request->headers->get('X-Inertia-Partial-Except')) : [];
    }

    /**
     * @param array<string, mixed> $props
     * @param ?Closure(array<string, mixed>): array<string, mixed> $normalize
     * @return array<string, mixed>
     */
    public function apply(array $props, ?Closure $normalize): array
    {
        $values = self::select($props, $this->only, $this->except);
        if ($normalize !== null) {
            $values = $normalize($values);
            // DTO fields and their serialized names only exist after normalization.
            if (str_contains(implode('', [...$this->only, ...$this->except]), '.')) {
                $values = self::select($values, $this->only, $this->except);
            }
        }

        return $values;
    }

    /** Whether a partial reload asks for this prop, or for a field inside it. */
    public function names(string $prop): bool
    {
        return array_filter($this->only, static fn(string $path): bool => str_starts_with(
            $path . '.',
            $prop . '.',
        )) !== [];
    }

    /** @return list<string> */
    private static function paths(?string $header): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', $header ?? '')),
            static fn(string $name): bool => $name !== '',
        ));
    }

    /**
     * @template K of array-key
     * @param array<K, mixed> $props
     * @param list<string> $only
     * @param list<string> $except
     * @return array<K, mixed>
     */
    private static function select(array $props, array $only, array $except, string $prefix = ''): array
    {
        // Inertia replaces lists as a whole. Filtering indices can turn a list into a JSON object.
        if (array_is_list($props)) {
            $only = [];
            $except = [];
        }
        foreach ($props as $name => $value) {
            $path = $prefix . $name;
            $selected = array_filter($only, static fn(string $candidate): bool => str_starts_with(
                $candidate . '.',
                $path . '.',
            ));
            if ($only && !$selected || in_array($path, $except, true)) {
                unset($props[$name]);
                continue;
            }

            if ($value instanceof Closure) {
                $value = $value();
            }
            if ($value instanceof Prop) {
                throw new LogicException(
                    "Prop '$path' uses defer(), optional(), merge() or scroll() inside another value. "
                    . 'Move it to the top level of render().',
                );
            }
            $props[$name] = is_array($value)
                ? self::select($value, in_array($path, $only, true) ? [] : $only, $except, $path . '.')
                : $value;
        }

        return $props;
    }
}
