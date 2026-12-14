<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

/** @internal */
final readonly class SsrRenderer
{
    public function __construct(
        private ?HttpClientInterface $http = null,
        private ?LoggerInterface $logger = null,
        private ?string $url = null,
        private float $timeout = 1.0,
    ) {}

    /**
     * @param array<string, mixed> $page
     * @return array{head: string, body: string}|null
     */
    public function render(array $page): ?array
    {
        if (!$this->url) {
            return null;
        }
        if (!$this->http) {
            $this->logger?->warning('Install symfony/http-client to enable Liaison SSR.');

            return null;
        }

        try {
            $rendered = $this->http->request('POST', rtrim($this->url, '/') . '/render', [
                'json' => $page,
                'max_duration' => $this->timeout,
                'max_redirects' => 0,
            ])->toArray();

            $head = $rendered['head'] ?? null;
            $body = $rendered['body'] ?? null;
            // The Vue adapter includes the bootstrap script in the rendered body.
            if (
                !is_string($body)
                || !str_contains($body, 'data-page=')
                || !is_array($head)
                || !array_all($head, static fn(mixed $tag): bool => is_string($tag))
            ) {
                throw new UnexpectedValueException('Expected an Inertia SSR response with head and body.');
            }

            return ['head' => implode("\n", $head), 'body' => $body];
        } catch (ExceptionInterface|UnexpectedValueException $error) {
            $this->logger?->warning('Liaison SSR failed. Rendering in the browser.', ['exception' => $error]);

            return null;
        }
    }
}
