<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** @internal Turn responses that an Inertia visit cannot follow into browser navigation. */
final class VisitSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            // Run after routing and the firewall, but before a Twig controller consumes its flash messages.
            KernelEvents::REQUEST => ['onRequest', 7],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public static function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (
            !$event->isMainRequest()
            || !$request->isMethod('GET')
            || $request->headers->get('X-Inertia') !== 'true'
            || $request->attributes->getBoolean('_liaison')
        ) {
            return;
        }

        $event->setResponse(new Response('', Response::HTTP_CONFLICT, [
            'X-Inertia-Location' => $request->getSchemeAndHttpHost() . PageUrl::current($request),
            'Cache-Control' => 'private, no-store',
            'Vary' => 'X-Inertia',
        ]));
    }

    public static function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $target = $response->headers->get('Location') ?? '';
        if (
            !$event->isMainRequest()
            || $target === ''
            || !$response->isRedirect()
            || $request->headers->get('X-Inertia') !== 'true'
            || $request->headers->get('Purpose') === 'prefetch'
        ) {
            return;
        }

        if (!PageUrl::isSameOrigin($request, $target)) {
            self::replaceLocation($response, 'X-Inertia-Location', $target);
        } elseif (str_contains($target, '#')) {
            self::replaceLocation($response, 'X-Inertia-Redirect', $target);
        } elseif (
            $response->getStatusCode() === Response::HTTP_FOUND
            && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE'], true)
        ) {
            $response->setStatusCode(Response::HTTP_SEE_OTHER);
        }

        $response->setVary('X-Inertia', false);
    }

    private static function replaceLocation(Response $response, string $header, string $target): void
    {
        $response->setStatusCode(Response::HTTP_CONFLICT);
        $response->setContent('');
        $response->headers->remove('Location');
        $response->headers->set($header, $target);
    }
}
