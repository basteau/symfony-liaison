<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

/** @internal */
final readonly class AssetVersion
{
    public function __construct(
        private string $version = '',
        private string $entrypoints = '',
    ) {}

    public function current(): string
    {
        if ($this->version !== '' || !is_readable($this->entrypoints)) {
            return $this->version;
        }
        return (string) hash_file('sha256', $this->entrypoints);
    }
}
