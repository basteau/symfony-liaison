<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Basteau\Liaison\Generation\PageSources;
use Basteau\Liaison\ProjectLayout;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Throwable;

/**
 * @internal Record requests for Inertia's browser extension. Registered in debug mode only.
 * @see https://laravel.com/inertia/docs/devtools-protocol
 */
final readonly class DevTools implements EventSubscriberInterface
{
    // The extension fetches an entry once, right after its response, and keeps its own copy.
    private const int LIMIT = 100;

    public function __construct(
        private RouterInterface $router,
        private ProjectLayout $layout,
        private string $projectDir,
        private string $directory,
        private ?LoggerInterface $logger = null,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            // Answer before routing and the firewall, so apps need no route or access rule.
            KernelEvents::REQUEST => ['onRequest', 200],
            // Record the response as the browser receives it, including the profiler's headers.
            KernelEvents::RESPONSE => ['onResponse', -2048],
        ];
    }

    /** @param array<string, mixed> $page The page object that the browser receives. */
    public function rendered(Request $request, array $page, PageProps $selected): void
    {
        // Frame 0 is Liaison::render(), called from the controller.
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1] ?? [];
        $request->attributes->set('_liaison.page', [
            'page' => $page,
            'props' => DevToolsProps::describe($request, $selected),
            'source' => isset($caller['file'], $caller['line'])
                ? ['file' => $caller['file'], 'line' => $caller['line']]
                : null,
        ]);
    }

    public function onRequest(RequestEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!$event->isMainRequest() || !preg_match('~^/_inertia/devtools/entries/([^/]+)$~D', $path, $matches)) {
            return;
        }

        $file = "$this->directory/$matches[1].json";
        $event->setResponse(
            preg_match('/^[0-9a-f]+$/D', $matches[1]) && is_file($file)
                ? new JsonResponse($this->read($file), headers: ['Cache-Control' => 'private, no-store'])
                : new Response('', Response::HTTP_NOT_FOUND),
        );
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (
            !$event->isMainRequest()
            || !$request->attributes->getBoolean('_liaison')
            && !$request->attributes->has('_liaison.page')
            && $request->headers->get('X-Inertia') !== 'true'
        ) {
            return;
        }

        try {
            $this->record($request, $event->getResponse());
        } catch (Throwable $failure) {
            $this->logger?->warning('Liaison could not record a request for the Inertia devtools.', [
                'exception' => $failure,
            ]);
        }
    }

    private function record(Request $request, Response $response): void
    {
        // Start with the time, so that sorting by name sorts by age.
        $id = sprintf('%014x', (int) (microtime(true) * 1_000_000)) . bin2hex(random_bytes(8));
        $entry = DevToolsEntry::describe($id, $request, $response);
        $files = new Filesystem();
        $files->dumpFile(
            "$this->directory/$id.json",
            json_encode($entry, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        );
        $files->remove(array_slice(array_reverse(glob("$this->directory/*.json") ?: []), self::LIMIT));

        $prefetch = $request->headers->get('Purpose') === 'prefetch';
        $response->headers->set('X-Inertia-Devtools-Id', $id);
        $response->headers->set('X-Inertia-Devtools-Parent-Out', $prefetch ? $id : $entry['__meta']['batchId'] ?? $id);
        $base = $request->getBaseUrl();
        if ($base !== '') {
            $response->headers->set('X-Inertia-Devtools-Base-Path', $base);
        }

        $html = $response->getContent();
        if ($entry['__meta']['requestType'] !== 'initial' || $html === false) {
            return;
        }
        $end = strripos($html, '</body>');
        if ($end !== false) {
            $attribute = $base === '' ? '' : ' data-inertia-devtools-base-path="' . htmlspecialchars($base) . '"';
            $tag = "<script data-inertia-devtools-id$attribute type=\"application/json\">\"$id\"</script>";
            $response->setContent(substr_replace($html, $tag, $end, 0));
        }
    }

    /** Look up the route pattern and the page file here, so that recording doesn't slow the page down. */
    private function read(string $file): stdClass
    {
        /** @var stdClass $entry */
        $entry = json_decode((string) file_get_contents($file), flags: JSON_THROW_ON_ERROR);
        /** @var object{name: ?string, locale: string, uri: string} $route */
        $route = $entry->route;
        if ($route->name !== null) {
            $routes = $this->router->getRouteCollection();
            $route->uri = ($routes->get($route->name) ?? $routes->get("$route->name.$route->locale"))?->getPath() ?? '';
        }
        $page = (new PageSources($this->layout))->find($this->projectDir)[$entry->__meta->component ?? ''] ?? null;
        $entry->componentPath = $page === null ? null : "$this->projectDir/$page";

        return $entry;
    }
}
