<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** @internal */
final class RedirectSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onResponse'];
    }

    public static function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if (
            !$event->isMainRequest()
            || !$response instanceof RedirectResponse
            || !in_array($request->attributes->get(RouteKind::class), [RouteKind::Action, RouteKind::Page], true)
            || $request->headers->get('X-Inertia') !== 'true'
            || $request->headers->get('Purpose') === 'prefetch'
        ) {
            return;
        }

        $target = $response->getTargetUrl();
        if (str_contains($target, '#')) {
            $response->setStatusCode(Response::HTTP_CONFLICT);
            $response->setContent('');
            $response->headers->remove('Location');
            $response->headers->set('X-Inertia-Redirect', $target);
        } elseif (
            $response->getStatusCode() === 302
            && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE'], true)
        ) {
            $response->setStatusCode(Response::HTTP_SEE_OTHER);
        }

        $response->setVary('X-Inertia', false);
    }
}
