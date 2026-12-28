<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

/** @internal */
final readonly class AssetVersion
{
    public function __construct(
        private string $entrypoints = '',
        private bool $production = false,
    ) {}

    public function current(): string
    {
        return is_readable($this->entrypoints) ? (string) hash_file('sha256', $this->entrypoints) : '';
    }

    /** @return array<string, list<string>> */
    public function files(string $base): array
    {
        if ($this->entrypoints === '') {
            return [];
        }
        $manifest = $this->manifest();
        $server = $manifest['devServer'] ?? [];
        $entry = $manifest['entryPoints']['liaison'] ?? [];
        if (!($entry['js'] ?? [])) {
            throw new \RuntimeException(
                "Missing Vite entry 'liaison' in {$this->entrypoints}. Name the input of your Vite config 'liaison'.",
            );
        }
        $files = [];
        foreach ([
            'js' => [...array_values(array_filter([$server['client'] ?? null])), ...$entry['js']],
            'css' => $entry['css'] ?? [],
            'preload' => $entry['preload'] ?? [],
            // @vitejs/plugin-react cannot add its preamble when Symfony renders the document.
            'refresh' => array_values(array_filter([$server['reactRefresh'] ?? null])),
        ] as $kind => $urls) {
            $files[$kind] = array_map(static fn(string $url): string => str_starts_with($url, '/')
                || str_contains($url, '://')
                    ? $url
                    : "$base/$url", $urls);
        }

        return $files;
    }

    /** @return array{entryPoints:array<string,array<string,list<string>>>, devServer?:array{client?:string,reactRefresh?:string|null}|null} */
    private function manifest(): array
    {
        if (!is_file($this->entrypoints)) {
            throw new \RuntimeException("Missing {$this->entrypoints}. Run the frontend build or start Vite.");
        }
        /** @var array{entryPoints:array<string,array<string,list<string>>>, devServer?:array{client?:string,reactRefresh?:string|null}|null} $manifest */
        $manifest = json_decode(
            (string) file_get_contents($this->entrypoints),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
        if ($this->production && isset($manifest['devServer'])) {
            throw new \RuntimeException(
                "{$this->entrypoints} points to a Vite development server. Deploy the production frontend build.",
            );
        }

        return $manifest;
    }
}
