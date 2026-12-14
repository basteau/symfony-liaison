<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** @internal */
final readonly class LiaisonSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CsrfTokenManagerInterface $csrf,
        private SerializerInterface $serializer,
        private RouterInterface $router,
        private string $csrfId = 'submit',
        private ?NameConverterInterface $names = null,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'onController',
            KernelEvents::VIEW => 'onView',
            KernelEvents::EXCEPTION => ['onException', 16],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->attributes->getBoolean('_liaison')) {
            return;
        }

        if (!$request->isMethodSafe()) {
            $token = new CsrfToken($this->csrfId, $request->headers->get('X-CSRF-Token') ?? '');
            if (!$this->csrf->isTokenValid($token)) {
                throw new AccessDeniedHttpException('Invalid CSRF token.');
            }
        }

        $reflection = $event->getControllerReflector();
        $kind = RouteKind::classify($request->getMethod(), $request->getRequestFormat(), $reflection);
        $request->attributes->set(RouteKind::class, $kind);

        if ($kind === RouteKind::Action || $kind === RouteKind::Json) {
            $input = MappedInput::forController($reflection, $request->getMethod());
            if ($input !== null) {
                $request->attributes->set('_liaison.input', $input->key);
            }
        }
    }

    public function onView(ViewEvent $event): void
    {
        if (!$event->isMainRequest() || $event->getRequest()->attributes->get(RouteKind::class) !== RouteKind::Json) {
            return;
        }

        $json = $this->serializer->serialize($event->getControllerResult(), 'json');
        $event->setResponse(JsonResponse::fromJsonString($json));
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

        $messages = ValidationErrors::messages($failure, $this->names, $request->attributes->get('_liaison.input'));
        if ($request->attributes->get(RouteKind::class) === RouteKind::Json) {
            $errors = array_map(static fn(string $message): array => [$message], $messages);
            $event->setResponse(new JsonResponse(['errors' => $errors], 422));

            return;
        }

        if (
            $request->headers->get('X-Inertia') !== 'true'
            || !$request->hasSession()
            || $request->attributes->get('_stateless')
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
