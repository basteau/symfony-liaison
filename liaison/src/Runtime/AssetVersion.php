<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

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
        if (!is_file($this->entrypoints)) {
            throw new \RuntimeException("Missing {$this->entrypoints}. Run the frontend build or start Vite.");
        }
        /** @var array{entryPoints:array<string,array<string,list<string>>>, devServer?:array{client?:string}|null} $manifest */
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
        $files = $manifest['entryPoints']['liaison'] ?? [];
        if (!($files['js'] ?? [])) {
            throw new \RuntimeException("Missing Vite entry 'liaison' in {$this->entrypoints}.");
        }
        $client = $manifest['devServer']['client'] ?? null;
        if ($client !== null) {
            array_unshift($files['js'], $client);
        }
        $files = array_intersect_key($files, array_flip(['js', 'css', 'preload']));
        foreach ($files as $kind => $urls) {
            foreach ($urls as $key => $url) {
                if (!str_starts_with($url, '/') && !str_contains($url, '://')) {
                    $files[$kind][$key] = $base . '/' . $url;
                }
            }
        }
        return $files;
    }
}
