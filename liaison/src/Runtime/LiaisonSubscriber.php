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
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @internal */
final readonly class LiaisonSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private CsrfTokenManagerInterface $csrf,
        private SerializerInterface $serializer,
        private string $csrfId,
        private ValidatorInterface $validator,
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

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $input = $request->attributes->get('_liaison.input');
        if (
            !$event->isMainRequest()
            || !$request->isMethod('POST')
            || !$input instanceof MappedInput
            || !$input->files
        ) {
            return;
        }

        MultipartPayload::checkFiles($request, $input);
        $arguments = $event->getArguments();
        foreach ($arguments as $index => $argument) {
            if ($argument instanceof MapRequestPayload && $argument->metadata->getType() === $input->dto) {
                $arguments[$index] = MultipartPayload::mapping($request, $input, $argument);
            }
            if (!$argument instanceof MapUploadedFile) {
                continue;
            }
            $name = $argument->name ?? $argument->metadata->getName();
            $parameter = $input->files[$name];
            if (
                $request->files->get($name) !== null
                || MappingAttribute::optional($parameter)
                || MappingAttribute::multiple($parameter)
            ) {
                continue;
            }
            // Symfony skips validation for null and otherwise throws a bare HTTP exception.
            $context = $this->validator->startContext()->atPath($name);
            if ($argument->constraints) {
                $context->validate(null, $argument->constraints);
            }
            if (!count($context->getViolations())) {
                $context->validate(null, new NotNull());
            }
            $violations = $context->getViolations();
            throw HttpException::fromStatusCode(
                $argument->validationFailedStatusCode,
                (string) $violations[0]->getMessage(),
                new ValidationFailedException(null, $violations),
            );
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
