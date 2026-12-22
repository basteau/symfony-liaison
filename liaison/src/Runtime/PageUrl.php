<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/** @internal */
final class PageUrl
{
    public static function current(Request $request): string
    {
        // getBaseUrl includes the trusted proxy prefix. Keep the browser's original query order.
        $query = strstr($request->getRequestUri(), '?') ?: '';

        return $request->getBaseUrl() . $request->getPathInfo() . $query;
    }

    public static function isSameOrigin(Request $request, string $target): bool
    {
        $url = parse_url($target);
        if ($url === false) {
            return false;
        }
        if (!isset($url['host'])) {
            return !isset($url['scheme']);
        }

        $scheme = strtolower($url['scheme'] ?? $request->getScheme());
        return (
            $scheme === $request->getScheme()
            && strcasecmp($url['host'], $request->getHost()) === 0
            && ($url['port'] ?? ($scheme === 'https' ? 443 : 80)) === (int) $request->getPort()
        );
    }

    /** Only send invalid submissions back to a local, participating GET page. */
    public static function referrer(Request $request, RouterInterface $router): ?string
    {
        // A strict Referrer-Policy trims or removes Referer, so the client also sends its page.
        $target = $request->headers->get('X-Liaison-Page') ?? $request->headers->get('Referer') ?? '';
        $origin = $request->getSchemeAndHttpHost();
        if (str_starts_with($target, $origin . '/')) {
            $target = substr($target, strlen($origin));
        }
        $target = explode('#', $target, 2)[0];

        $base = $request->getBaseUrl();
        if (!str_starts_with($target, $base . '/') || str_starts_with($target, '//') || str_contains($target, '\\')) {
            return null;
        }

        $context = $router->getContext();
        $get = clone $context;
        $get->setMethod('GET');
        $router->setContext($get);
        try {
            $route = $router->match(explode('?', substr($target, strlen($base)), 2)[0]);
        } catch (ResourceNotFoundException|MethodNotAllowedException) {
            return null;
        } finally {
            $router->setContext($context);
        }

        return filter_var($route['_liaison'] ?? false, FILTER_VALIDATE_BOOL) && ($route['_format'] ?? null) !== 'json'
            ? $target
            : null;
    }
}
