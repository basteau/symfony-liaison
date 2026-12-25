<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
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
        private string $csrfId,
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

        $input = MappedInput::forController($event->getControllerReflector(), $request->getMethod());
        if ($input instanceof MappedInput && $input->validationStatuses !== []) {
            $request->attributes->set('_liaison.input', $input);
        }
    }

    public function onView(ViewEvent $event): void
    {
        $request = $event->getRequest();
        if (
            !$event->isMainRequest()
            || !$request->attributes->getBoolean('_liaison')
            || $request->getRequestFormat() !== 'json'
        ) {
            return;
        }

        $result = $event->getControllerResult();
        $event->setResponse(
            $result === null
                ? new Response(status: Response::HTTP_NO_CONTENT)
                : JsonResponse::fromJsonString($this->serializer->serialize($result, 'json')),
        );
    }
}
