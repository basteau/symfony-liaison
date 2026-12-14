<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use Closure;
use Kuleuven\Liaison\Runtime\Deferred;
use Kuleuven\Liaison\Runtime\Live;
use Kuleuven\Liaison\Runtime\PageProps;
use Kuleuven\Liaison\Runtime\PageUrl;
use Kuleuven\Liaison\Runtime\SsrRenderer;
use LogicException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Twig\Environment;

final readonly class Liaison
{
    /** @param iterable<SharedProps> $sharedProps */
    public function __construct(
        private RequestStack $requests,
        private NormalizerInterface $serializer,
        private Environment $twig,
        private CsrfTokenManagerInterface $csrf,
        private SsrRenderer $renderer,
        private string $version = '',
        private string $csrfId = 'submit',
        private string $template = '@Liaison/app.html.twig',
        private string $projectDir = '',
        private bool $ssrEnabled = false,
        private bool $doubleSubmit = false,
        private iterable $sharedProps = [],
    ) {}

    /** @param array<string, mixed> $props */
    public function render(string $component, array $props = [], ?bool $ssr = null): Response
    {
        $request = $this->request();
        $visit = $request->headers->get('X-Inertia') === 'true';
        $version = $this->assetVersion();
        $url = PageUrl::current($request);

        // Check before consuming errors or invoking any lazy providers.
        if (
            $visit
            && $request->isMethod('GET')
            && $version !== ''
            && $request->headers->get('X-Inertia-Version') !== $version
        ) {
            $response = $this->location($request->getSchemeAndHttpHost() . $url);
            $response->headers->set('X-Inertia-Version', $version);

            return $response;
        }

        $selected = PageProps::resolve(
            $request,
            $component,
            $props,
            fn(array $values): array => (array) $this->serializer->normalize($values, 'json'),
            $this->sharedProps,
        );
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

        $page = $this->withSessionData($request, $page, $selected->partial);

        if ($visit) {
            $response = new JsonResponse($page, headers: ['X-Inertia' => 'true']);
        } else {
            $render =
                ($ssr ?? $this->ssrEnabled)
                && $request->isMethod('GET')
                && $this->requests->getMainRequest() === $request;
            $response = new Response($this->twig->render($this->template, [
                'page' => $page,
                'ssr' => $render ? $this->renderer->render($page) : null,
                'doubleSubmit' => $this->doubleSubmit,
                'csrf' => $this->csrf->getToken($this->csrfId)->getValue(),
            ]));
        }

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

    private function assetVersion(): string
    {
        if ($this->version !== '' || $this->projectDir === '') {
            return $this->version;
        }

        $path = $this->projectDir . '/public/build/entrypoints.json';

        return is_readable($path) ? (string) hash_file('sha256', $path) : '';
    }

    /**
     * @param array<string, mixed> $page
     * @return array<string, mixed>
     */
    private function withSessionData(Request $request, array $page, bool $partial): array
    {
        if (
            $this->requests->getMainRequest() !== $request
            || $request->isMethod('HEAD')
            || $request->headers->get('Purpose') === 'prefetch'
            || $request->attributes->get('_stateless')
            || !$request->hasSession()
        ) {
            return $page;
        }

        $session = $request->getSession();
        if (!$session->isStarted() && !$request->hasPreviousSession()) {
            return $page;
        }

        $pending = $session->get('_liaison.errors');
        // A poll or live refresh may race the redirect that owns the validation errors.
        if (
            is_array($pending)
            && $pending['url'] === $page['url']
            && (!$partial || ($pending['selection'] ?? null) === PageProps::selection($request))
        ) {
            $session->remove('_liaison.errors');
            $page['props']['errors'] = $pending['messages'];
        }

        // A deferred reload preserves the client's current flash. Leave new messages for the next visit.
        if (!$partial && $session instanceof FlashBagAwareSessionInterface) {
            $flash = [];
            foreach ($session->getFlashBag()->get('liaison') as $message) {
                $flash = array_replace($flash, is_array($message) ? $message : ['message' => $message]);
            }
            if ($flash) {
                $page['flash'] = $this->serializer->normalize($flash, 'json');
            }
        }

        return $page;
    }

    private function privateResponse(Response $response): Response
    {
        $response->setVary('X-Inertia', false);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
