<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use Basteau\Liaison\Runtime\AssetVersion;
use Basteau\Liaison\Runtime\DevTools;
use Basteau\Liaison\Runtime\DocumentRenderer;
use Basteau\Liaison\Runtime\PageProps;
use Basteau\Liaison\Runtime\PageSession;
use Basteau\Liaison\Runtime\PageUrl;
use Basteau\Liaison\Runtime\Prop;
use Closure;
use LogicException;
use Psr\Log\LoggerInterface;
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
        private ?LoggerInterface $logger = null,
        private bool $encryptHistory = false,
        private ?DevTools $devtools = null,
    ) {}

    /**
     * Show a page: an HTML document on the first visit, and JSON when Inertia asks for it.
     *
     * Generation reads this call, so write the name as a constant string and give every prop a known type.
     *
     * @param string $component The page file without its extension, such as 'Projects/Show'.
     * @param array<string, mixed> $props Everything here reaches the browser.
     * @param ?bool $ssr Overrides liaison.ssr.enabled for this page.
     */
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
            'sharedProps' => ['errors', 'liaison', ...array_keys($selected->shared)],
            'url' => $url,
            'version' => $version,
            'encryptHistory' => $this->encryptHistory,
        ];
        foreach ($selected->failures as $prop => $failure) {
            $this->logger?->error("The deferred prop '$prop' of $component failed.", ['exception' => $failure]);
        }

        $main = $this->requests->getMainRequest() === $request;
        if ($main) {
            $page = PageSession::apply($request, $page, $selected, $this->serializer);
        }

        $page += $selected->metadata;
        $response = $visit
            ? new JsonResponse($page, headers: ['X-Inertia' => 'true'])
            : $this->documents->render($request, $page, $main, $ssr);
        if ($main) {
            $this->devtools?->rendered($request, $page, $selected);
        }

        return $this->privateResponse($response);
    }

    /**
     * Load a prop after the first render. Props in one group load in one request.
     *
     * If the provider throws, Liaison logs the exception and <Deferred> shows its rescue slot.
     *
     * @template T
     * @param Closure(): T $provider
     * @return Prop<T>
     */
    public function defer(Closure $provider, string $group = 'default'): Prop
    {
        return new Prop($provider, group: $group);
    }

    /**
     * Load a prop only when a partial reload names it, as in router.reload({ only: ['members'] }).
     *
     * @template T
     * @param Closure(): T $provider
     * @return Prop<T>
     */
    public function optional(Closure $provider): Prop
    {
        return new Prop($provider, optional: true);
    }

    /**
     * Append a reloaded list to the one that the browser already has.
     *
     * @template T of array
     * @param (Closure(): T)|Prop<T> $provider A closure, or the result of defer() or optional().
     * @param ?string $matchOn Field that identifies an item, such as 'id'. A match replaces the old item.
     * @return Prop<T>
     */
    public function merge(Closure|Prop $provider, ?string $matchOn = null): Prop
    {
        return $provider instanceof Prop
            ? new Prop($provider->provider, $provider->group, $provider->optional, merge: true, matchOn: $matchOn)
            : new Prop($provider, merge: true, matchOn: $matchOn);
    }

    /**
     * Send one page of a list to Inertia's <InfiniteScroll>, which requests the next one.
     *
     * @template T of array
     * @param Closure(): T $provider The items on this page.
     * @param int $page The current page, starting at 1.
     * @param ?string $matchOn Field that identifies an item, such as 'id'. A match replaces the old item.
     * @param string $pageName The query parameter that holds the page number.
     * @return Prop<T>
     */
    public function scroll(
        Closure $provider,
        int $page,
        bool $hasMore,
        ?string $matchOn = null,
        string $pageName = 'page',
    ): Prop {
        return new Prop($provider, merge: true, matchOn: $matchOn, scroll: [
            'pageName' => $pageName,
            'previousPage' => $page > 1 ? $page - 1 : null,
            'nextPage' => $hasMore ? $page + 1 : null,
            'currentPage' => $page,
        ]);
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
