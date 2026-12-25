<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Basteau\Liaison\Liaison;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/** @internal Show an Inertia page when a page load fails. Registered outside debug mode only. */
final readonly class ErrorPageSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private Liaison $liaison,
        private string $component,
        private ?LoggerInterface $logger = null,
    ) {}

    public static function getSubscribedEvents(): array
    {
        // Run after Symfony logs the exception and before it renders its own error page.
        return [KernelEvents::EXCEPTION => ['onException', -64]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        $visit = $request->headers->get('X-Inertia') === 'true';
        if (
            !$event->isMainRequest()
            || !$request->isMethodCacheable()
            || $request->getRequestFormat() === 'json'
            // A failed poll or deferred prop must not replace the page that the user is on.
            || $request->headers->has('X-Inertia-Partial-Component')
            || !$visit && !$request->attributes->getBoolean('_liaison')
        ) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        try {
            // HttpKernel copies the status and headers from the exception to this response.
            $event->setResponse($this->liaison->render($this->component, ['status' => $status], ssr: false));
        } catch (Throwable $failure) {
            $this->logger?->error('Liaison could not render its error page.', ['exception' => $failure]);
        }
    }
}
