<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

/** @internal */
final readonly class SsrRenderer
{
    public function __construct(
        private string $url,
        private ?HttpClientInterface $http = null,
        private ?LoggerInterface $logger = null,
        private float $timeout = 1.0,
    ) {}

    /**
     * @param array<string, mixed> $page
     * @return array{head: string, body: string}|null
     */
    public function render(array $page): ?array
    {
        $start = microtime(true);
        try {
            return $this->document($page);
        } catch (ExceptionInterface|UnexpectedValueException $error) {
            // Symfony's default production logging drops warnings.
            $this->logger?->error('Liaison SSR failed. Rendering in the browser: {reason}', [
                'reason' => $error->getMessage(),
                'component' => $page['component'],
                'duration_ms' => round((microtime(true) - $start) * 1000, 1),
            ]);

            return null;
        }
    }

    /** Check that the renderer answers and belongs to this client build. */
    public function probe(string $build): void
    {
        $this->request([
            'component' => '',
            'url' => '/',
            'props' => ['errors' => new \stdClass()],
            'version' => $build,
        ]);
    }

    /**
     * @param array<string, mixed> $page
     * @return array{head: string, body: string}
     */
    private function document(array $page): array
    {
        $rendered = $this->request($page);
        $head = $rendered['head'] ?? null;
        $tags = is_array($head) ? array_filter($head, is_string(...)) : [];
        $body = $rendered['body'] ?? null;
        // Inertia includes the bootstrap script in the rendered body.
        if (!is_string($body) || !str_contains($body, 'data-page=') || $tags !== $head) {
            throw new UnexpectedValueException('Expected an Inertia SSR response with head and body.');
        }

        return ['head' => implode("\n", $tags), 'body' => $body];
    }

    /**
     * @param array<string, mixed> $page
     * @return array<array-key, mixed>
     */
    private function request(array $page): array
    {
        if (!$this->http) {
            throw new UnexpectedValueException('Install symfony/http-client to enable Liaison SSR.');
        }
        $page['deadline'] = (int) ceil((microtime(true) + $this->timeout) * 1000);
        $rendered = $this->http->request('POST', rtrim($this->url, '/') . '/render', [
            'json' => $page,
            'max_duration' => $this->timeout,
            'max_redirects' => 0,
        ])->toArray();

        if (($rendered['build'] ?? null) !== explode(':', (string) $page['version'], 2)[0]) {
            throw new UnexpectedValueException('SSR build mismatch. Deploy the matching renderer and client assets.');
        }

        return $rendered;
    }
}
