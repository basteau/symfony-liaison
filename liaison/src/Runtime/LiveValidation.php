<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\RequestPayloadValueResolver;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @internal Answer Inertia's live validation with Symfony's own mapping and constraints, without running the action. */
final readonly class LiveValidation implements EventSubscriberInterface
{
    public function __construct(
        private RequestPayloadValueResolver $mapper,
        private ValidatorInterface $validator,
        private FieldCheck $fields,
        private ?NameConverterInterface $names = null,
    ) {}

    public static function getSubscribedEvents(): array
    {
        $mapper = RequestPayloadValueResolver::getSubscribedEvents()[KernelEvents::CONTROLLER_ARGUMENTS];
        $priority = is_array($mapper) ? $mapper['priority'] ?? $mapper[1] ?? 0 : 0;

        return [
            // Run after access attributes and just before Symfony maps the arguments. The priority differs per Symfony
            // version. An action whose input was never mapped can't run, even if another listener stops this event.
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', (int) $priority + 1],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    /** An action without mapped input has nothing to validate, so it treats the request as an ordinary write. */
    public static function requested(Request $request, mixed $input): bool
    {
        return $input instanceof MappedInput && $input->validationStatuses !== [] && self::marked($request);
    }

    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $input = $request->attributes->get('_liaison.input');
        if (!$event->isMainRequest() || !$input instanceof MappedInput || !self::requested($request, $input)) {
            return;
        }

        Uploads::check($request, $input);
        $only = self::only($request);
        $messages = [];
        // Map each argument by itself. Symfony stops at the first that fails and would hide errors in the others.
        foreach ($event->getArguments() as $index => $argument) {
            if ($argument instanceof MapRequestPayload) {
                $found = $this->failures(
                    $event,
                    $index,
                    MultipartPayload::mapping($request, $input, $argument),
                    $input,
                );
                $messages += $found + $this->fields->messages($request, $input, $argument, $only ?? [], $found);
            } elseif ($argument instanceof MapUploadedFile) {
                $name = $argument->name ?? $argument->metadata->getName();
                // The client leaves files out unless the form validates them, so a missing file is no error by itself.
                if ($only === null || self::covers($only, $name)) {
                    $messages += $this->failures($event, $index, $argument, $input);
                }
            }
        }
        if ($only !== null) {
            $messages = array_filter(
                $messages,
                static fn(string $path): bool => self::covers($only, $path),
                ARRAY_FILTER_USE_KEY,
            );
        }

        $response = $messages
            ? new JsonResponse(['errors' => $messages], Response::HTTP_UNPROCESSABLE_ENTITY)
            : new Response(status: Response::HTTP_NO_CONTENT, headers: ['Precognition-Success' => 'true']);
        // Symfony 8 finishes attributes such as #[Lock] on the response, so keep those of the action.
        $event->setController(static fn(): Response => $response, $event->getAttributes('*'));
        $event->setArguments([]);
    }

    /** The client refuses any answer without this header, also a denial or a server error. */
    public static function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if (
            $event->isMainRequest()
            && $request->attributes->getBoolean('_liaison')
            && self::marked($request)
            && ($response->getStatusCode() >= 400 || $response->headers->has('Precognition-Success'))
        ) {
            $response->headers->set('Precognition', 'true');
        }
    }

    /** @return array<string, non-empty-list<string>> */
    private function failures(
        ControllerArgumentsEvent $event,
        int $index,
        MapRequestPayload|MapQueryString|MapUploadedFile $argument,
        MappedInput $input,
    ): array {
        $arguments = array_map(static fn(mixed $other): mixed => $other instanceof MapRequestPayload
            || $other instanceof MapUploadedFile
                ? null
                : $other, $event->getArguments());
        $arguments[$index] = $argument;
        $single = clone $event;
        $single->setArguments($arguments);
        try {
            if ($argument instanceof MapUploadedFile) {
                Uploads::requireFile($event->getRequest(), $input, $argument, $this->validator);
            }
            $this->mapper->onKernelControllerArguments($single);
        } catch (HttpExceptionInterface $exception) {
            $failure = ValidationErrors::failure($exception, $input);
            if ($failure === null) {
                throw $exception;
            }

            return ValidationErrors::messages($failure, $this->names, $input);
        }

        return [];
    }

    private static function marked(Request $request): bool
    {
        return !$request->isMethodSafe() && $request->headers->get('Precognition') === 'true';
    }

    /** @return list<string>|null Null asks for every field. */
    private static function only(Request $request): ?array
    {
        $only = $request->headers->get('Precognition-Validate-Only');

        return $only === null ? null : array_values(array_filter(explode(',', $only), static fn($f) => $f !== ''));
    }

    /**
     * A field also covers the paths inside it.
     *
     * @param list<string> $only
     */
    private static function covers(array $only, string $path): bool
    {
        return array_any(
            $only,
            static fn(string $field): bool => $path === $field || str_starts_with($path, $field . '.'),
        );
    }
}
