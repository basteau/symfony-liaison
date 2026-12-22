<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Closure;

/**
 * @internal Create these with Liaison::defer(), optional(), merge() and scroll().
 * @template T
 */
final readonly class Prop
{
    /**
     * @param Closure(): T $provider
     * @param ?string $group Load after the first render, together with the other props in this group.
     * @param bool $optional Only load when a partial reload names the prop.
     * @param bool $merge Add a partial result to the list that the browser already has.
     * @param ?string $matchOn Replace items that have the same value in this field.
     * @param array{pageName: string, previousPage: ?int, nextPage: ?int, currentPage: int}|null $scroll
     */
    public function __construct(
        public Closure $provider,
        public ?string $group = null,
        public bool $optional = false,
        public bool $merge = false,
        public ?string $matchOn = null,
        public ?array $scroll = null,
    ) {}
}
