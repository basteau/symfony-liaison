<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Closure;
use Kuleuven\Liaison\Runtime\AssetVersion;
use Kuleuven\Liaison\Runtime\Deferred;
use Kuleuven\Liaison\Runtime\DocumentRenderer;
use Kuleuven\Liaison\Runtime\Live;
use Kuleuven\Liaison\Runtime\PageProps;
use Kuleuven\Liaison\Runtime\PageSession;
use Kuleuven\Liaison\Runtime\PageUrl;
use LogicException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class Liaison
{
    /** @param iterable<SharedProps> $sharedProps */
    public function __construct(
        private RequestStack $requests,
        private NormalizerInterface $serializer,
        private DocumentRenderer $documents,
        private AssetVersion $assets = new AssetVersion(),
        private iterable $sharedProps = [],
    ) {}

    /** @param array<string, mixed> $props */
    public function render(string $component, array $props = [], ?bool $ssr = null): Response
    {
        $request = $this->request();
        $visit = $request->headers->get('X-Inertia') === 'true';
        // A locale change needs a fresh document, including its catalog and routing context.
        $version = $this->assets->current() . ':' . $request->getLocale();
        $url = PageUrl::current($request);

        // Check before consuming errors or invoking any lazy providers.
        if ($visit && $request->isMethod('GET') && $request->headers->get('X-Inertia-Version') !== $version) {
            $response = $this->location($request->getSchemeAndHttpHost() . $url);
            $response->headers->set('X-Inertia-Version', $version);

            return $response;
        }

        $selected = PageProps::resolve($request, $component, $props, $this->normalizeProps(...), $this->sharedProps);
        $page = [
            'component' => $component,
            'props' => [
                'errors' => (object) [],
                'liaison' => [
                    'locale' => $request->getLocale(),
                    'baseUrl' => $request->getBaseUrl(),
                    'scheme' => $request->getScheme(),
                    'host' => $request->getHost(),
                    'httpPort' => $request->isSecure() ? 80 : $request->getPort(),
                    'httpsPort' => $request->isSecure() ? $request->getPort() : 443,
                ],
                ...$selected->values,
            ],
            'sharedProps' => ['errors', 'liaison', ...$selected->sharedKeys],
            'url' => $url,
            'version' => $version,
        ];
        if ($selected->deferred) {
            $page['deferredProps'] = $selected->deferred;
        }

        if ($selected->live) {
            $page['liveProps'] = $selected->live;
        }

        $main = $this->requests->getMainRequest() === $request;
        if ($main) {
            $page = PageSession::apply($request, $page, $selected, $this->serializer);
        }

        $response = $visit
            ? new JsonResponse($page, headers: ['X-Inertia' => 'true'])
            : $this->documents->render($request, $page, $main, $ssr);

        return $this->privateResponse($response);
    }

    /**
     * @template T
     * @param Closure(): T $provider
     * @return Deferred<T>
     */
    public function defer(Closure $provider, string $group = 'default'): Deferred
    {
        return new Deferred($provider, $group);
    }

    /**
     * @template T
     * @param (Closure(): T)|Deferred<T> $provider
     * @return Live<T>
     */
    public function live(Closure|Deferred $provider, string $channel, string $event, string $type = 'private'): Live
    {
        return new Live($provider, $channel, $event, $type);
    }

    /** Force full document navigation, for instance to a Twig-only login page. */
    public function location(string $url): Response
    {
        $response = $this->request()->headers->get('X-Inertia') === 'true' ? new Response('', Response::HTTP_CONFLICT, [
                'X-Inertia-Location' => $url,
            ]) : new RedirectResponse($url);

        return $this->privateResponse($response);
    }

    private function request(): Request
    {
        return (
            $this->requests->getCurrentRequest() ?? throw new LogicException('Liaison needs an active HTTP request.')
        );
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function normalizeProps(array $values): array
    {
        // Symfony can normalize an empty array to an ArrayObject.
        if (!$values) {
            return [];
        }
        /** @var array<string, mixed> $normalized Symfony preserves the named top-level keys. */
        $normalized = $this->serializer->normalize($values, 'json');
        return $normalized;
    }

    private function privateResponse(Response $response): Response
    {
        $response->setVary('X-Inertia', false);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
