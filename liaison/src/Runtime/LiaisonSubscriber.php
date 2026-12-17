<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\SerializerInterface;

/** @internal */
final readonly class LiaisonSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CsrfTokenManagerInterface $csrf,
        private SerializerInterface $serializer,
        private string $csrfId = 'submit',
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'onController',
            KernelEvents::VIEW => 'onView',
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
            if ($input instanceof MappedInput) {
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
}
