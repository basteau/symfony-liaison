<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @internal */
final readonly class LiaisonSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CsrfTokenManagerInterface $csrf,
        private SerializerInterface $serializer,
        private string $csrfId,
        private ValidatorInterface $validator,
        private CsrfTokenManagerInterface $origin,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => 'onController',
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', 1],
            KernelEvents::VIEW => 'onView',
        ];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->attributes->getBoolean('_liaison')) {
            return;
        }

        $input = MappedInput::forController($event->getControllerReflector(), $request->getMethod());
        if (LiveValidation::requested($request, $input)) {
            // Inertia's validation client can't send a token. The action won't run, but another site must not ask either.
            if (!$this->origin->isTokenValid($this->origin->getToken($this->csrfId))) {
                throw new AccessDeniedHttpException('Validation request from another origin.');
            }
        } elseif (!$request->isMethodSafe()) {
            $token = new CsrfToken($this->csrfId, $request->headers->get('X-CSRF-Token') ?? '');
            if (!$this->csrf->isTokenValid($token)) {
                throw new AccessDeniedHttpException('Invalid CSRF token.');
            }
        }

        if ($input instanceof MappedInput && $input->validationStatuses !== []) {
            $request->attributes->set('_liaison.input', $input);
        }
    }

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $input = $request->attributes->get('_liaison.input');
        if (
            !$event->isMainRequest()
            || !$input instanceof MappedInput
            || LiveValidation::requested($request, $input)
            || !RequestBody::applies($request, $input)
        ) {
            return;
        }

        Uploads::check($request, $input);
        $arguments = $event->getArguments();
        foreach ($arguments as $index => $argument) {
            if ($argument instanceof MapRequestPayload) {
                $arguments[$index] = MultipartPayload::mapping($request, $input, $argument);
            }
            if ($argument instanceof MapUploadedFile) {
                Uploads::requireFile($request, $input, $argument, $this->validator);
            }
        }
        $event->setArguments($arguments);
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
