<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use ReflectionFunctionAbstract;
use ReflectionMethod;
use stdClass;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** @internal Describe one request and its response in the format of the Inertia devtools protocol. */
final class DevToolsEntry
{
    private const string SECRET_KEYS = '/passw|passcode|secret|token|api_?key|credential/i';
    private const string SECRET_HEADERS = '/cookie|authorization|^php-auth-|^x-(csrf|xsrf)-token$|api-?key/i';

    /**
     * @return array{
     *     __meta: array{batchId: ?string, requestType: string, ...},
     *     ...
     * }
     */
    public static function describe(string $id, Request $request, Response $response): array
    {
        /** @var array{page: array<string, mixed>, props: array<string, array<string, mixed>>, source: ?array{file: string, line: int}}|null $rendered */
        $rendered = $request->attributes->get('_liaison.page');
        $body = self::responseBody($response, $rendered['page'] ?? null);
        $time = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));
        $controller = $request->attributes->get('_controller');
        $location = $response->isRedirect() ? $response->headers->get('Location') : null;

        return [
            '__meta' => [
                'id' => $id,
                'tabUuid' => $request->headers->get('X-Inertia-Devtools-Tab'),
                'batchId' => $request->headers->get('X-Inertia-Devtools-Parent'),
                'visitId' => $request->headers->get('X-Inertia-Devtools-Visit'),
                'timestamp' => gmdate('Y-m-d\TH:i:s', (int) $time) . sprintf('.%03dZ', (int) (fmod($time, 1) * 1000)),
                'utime' => $time,
                'method' => $request->getMethod(),
                'url' => $request->getSchemeAndHttpHost() . PageUrl::current($request),
                'component' => $rendered['page']['component'] ?? null,
                'requestType' => self::type($request, $rendered !== null),
                'status' => $response->getStatusCode(),
                'redirectLocation' =>
                    $response->headers->get('X-Inertia-Location')
                    ?? $response->headers->get('X-Inertia-Redirect')
                    ?? $location,
                'serverTimingMs' => round((microtime(true) - $time) * 1000, 1),
            ],
            'http' => [
                'requestHeaders' => self::headers($request->headers),
                'responseHeaders' => self::headers($response->headers),
                'requestBody' => self::requestBody($request),
                'responseBody' => $body,
            ],
            // An empty PHP array would become a JSON list.
            'props' => (object) array_map(static fn(array $prop): object => (object) $prop, $rendered['props'] ?? []),
            'propValues' => $rendered === null ? new stdClass() : $body['value']->props ?? new stdClass(),
            'route' => array_filter([
                'actionSource' => is_string($controller) ? self::action($controller) : null,
            ])
                + [
                    'name' => $request->attributes->get('_route'),
                    'locale' => $request->getLocale(),
                    'uri' => '',
                    'action' => is_string($controller) ? $controller : null,
                ],
            'renderSource' => $rendered['source'] ?? null,
            'componentPath' => null,
        ];
    }

    private static function type(Request $request, bool $rendered): string
    {
        $headers = $request->headers;

        return match (true) {
            $headers->has('Precognition') => 'precognition',
            $headers->get('X-Inertia') !== 'true' => $rendered ? 'initial' : 'http',
            $headers->has('X-Inertia-Devtools-Deferred') => 'deferred',
            $headers->has('X-Inertia-Devtools-Poll') => 'poll',
            $headers->has('X-Inertia-Partial-Component') => 'partial',
            $headers->get('Purpose') === 'prefetch' => 'prefetch',
            default => 'navigate',
        };
    }

    /** @return array{status: string, value?: mixed, reason?: string} */
    private static function requestBody(Request $request): array
    {
        if ($request->getContentTypeFormat() === 'json') {
            $value = json_decode($request->getContent());
        } else {
            $files = $request->files->all();
            array_walk_recursive($files, static function (mixed &$file): void {
                if ($file instanceof UploadedFile) {
                    $file = $file->getClientOriginalName() . ' (' . $file->getClientMimeType() . ')';
                }
            });
            $value = array_replace_recursive($request->request->all(), $files);
        }

        return (
            $value === null || $value === []
                ? ['status' => 'empty']
                : ['status' => 'present', 'value' => self::redact($value)]
        );
    }

    /**
     * @param ?array<string, mixed> $page
     * @return array{status: string, value?: mixed, reason?: string}
     */
    private static function responseBody(Response $response, ?array $page): array
    {
        if ($page !== null) {
            // Props can still hold objects. Record the JSON that the browser receives.
            return [
                'status' => 'present',
                'value' => self::redact(json_decode(json_encode($page, JSON_THROW_ON_ERROR))),
            ];
        }

        $content = $response->getContent();

        return match (true) {
            $content === false => ['status' => 'omitted', 'reason' => 'streamed'],
            $content === '' => ['status' => 'empty'],
            str_contains($response->headers->get('Content-Type') ?? '', 'json') => [
                'status' => 'present',
                'value' => self::redact(json_decode($content)),
            ],
            default => ['status' => 'omitted', 'reason' => 'non-inertia-response'],
        };
    }

    /** Hide the values of secret keys at any depth. */
    private static function redact(mixed $value): mixed
    {
        if (!is_array($value) && !$value instanceof stdClass) {
            return $value;
        }

        $safe = [];
        foreach ((array) $value as $key => $child) {
            $safe[$key] = is_string($key) && preg_match(self::SECRET_KEYS, $key) ? '[REDACTED]' : self::redact($child);
        }

        return is_array($value) ? $safe : (object) $safe;
    }

    private static function headers(HeaderBag $headers): object
    {
        $safe = [];
        foreach ($headers->all() as $name => $values) {
            $safe[$name] = preg_match(self::SECRET_HEADERS, (string) $name) ? '[REDACTED]' : implode(', ', $values);
        }

        return (object) $safe;
    }

    /** @return array{file: string, line: int}|null */
    private static function action(string $controller): ?array
    {
        [$class, $method] = explode('::', $controller, 2) + [1 => '__invoke'];

        return class_exists($class) && method_exists($class, $method)
            ? self::source(new ReflectionMethod($class, $method))
            : null;
    }

    /** @return array{file: string, line: int}|null */
    public static function source(ReflectionFunctionAbstract $function): ?array
    {
        $file = $function->getFileName();
        $line = $function->getStartLine();

        return $file === false || $line === false ? null : ['file' => $file, 'line' => $line];
    }
}
