<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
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
        return [
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', PHP_INT_MIN],
            KernelEvents::EXCEPTION => ['onException', 16],
        ];
    }

    // Run after Symfony maps and validates the arguments, before invoking the controller.
    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getRequest()->attributes->remove('_liaison.input');
        }
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        $input = $request->attributes->get('_liaison.input');
        if (!$event->isMainRequest() || !$input instanceof MappedInput) {
            return;
        }

        // RequestPayloadValueResolver wraps its violations in an HTTP exception.
        // Leave application exceptions to the host's normal error handling.
        $exception = $event->getThrowable();
        if (
            !$exception instanceof HttpExceptionInterface
            || !in_array($exception->getStatusCode(), $input->validationStatuses, true)
        ) {
            return;
        }
        $failure = $exception->getPrevious();
        if (!$failure instanceof ValidationFailedException) {
            return;
        }

        $messages = ValidationErrors::messages($failure, $this->names, $input);
        if ($request->getRequestFormat() === 'json') {
            $errors = array_map(static fn(string $message): array => [$message], $messages);
            $event->setResponse(new JsonResponse(['errors' => (object) $errors], 422));

            return;
        }

        // An invalid query on a page has no form to return to. Keep Symfony's response.
        if (
            $request->isMethodSafe()
            || $request->headers->get('X-Inertia') !== 'true'
            || !$request->hasSession()
            || $request->attributes->getBoolean('_stateless')
        ) {
            return;
        }

        $url = PageUrl::referrer($request, $this->router);
        if ($url !== null) {
            PendingErrors::store($request, $url, $messages);
            $event->setResponse(new RedirectResponse($url, Response::HTTP_SEE_OTHER));
        }
    }
}
