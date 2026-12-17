<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** @internal */
final readonly class ValidationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private RouterInterface $router,
        private ?NameConverterInterface $names = null,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', 16]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->attributes->has('_liaison.input')) {
            return;
        }

        // RequestPayloadValueResolver wraps its violations in an HTTP exception.
        // Leave application exceptions to the host's normal error handling.
        $exception = $event->getThrowable();
        if (!$exception instanceof HttpExceptionInterface || !in_array($exception->getStatusCode(), [404, 422], true)) {
            return;
        }
        $failure = $exception->getPrevious();
        if (!$failure instanceof ValidationFailedException) {
            return;
        }

        $key = $request->attributes->get('_liaison.input');
        $messages = ValidationErrors::messages($failure, $this->names, is_string($key) ? $key : null);
        if ($request->attributes->get(RouteKind::class) === RouteKind::Json) {
            $errors = array_map(static fn(string $message): array => [$message], $messages);
            $event->setResponse(new JsonResponse(['errors' => $errors], 422));

            return;
        }

        if (
            $request->headers->get('X-Inertia') !== 'true'
            || !$request->hasSession()
            || $request->attributes->getBoolean('_stateless')
        ) {
            return;
        }

        $url = PageUrl::referrer($request, $this->router);
        if ($url !== null) {
            $bag = $request->headers->get('X-Inertia-Error-Bag');
            $request->getSession()->set('_liaison.errors', [
                'url' => $url,
                'selection' => PageProps::selection($request),
                'messages' => $bag ? [$bag => $messages] : $messages,
            ]);
            $event->setResponse(new RedirectResponse($url, Response::HTTP_SEE_OTHER));
        }
    }
}
