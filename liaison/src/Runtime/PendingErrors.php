<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;

/** @internal Return validation errors once, to the visit that follows the form redirect. */
final class PendingErrors
{
    private const KEY = '_liaison.errors';
    private const MAX_PENDING = 32;
    private const LIFETIME = 300;

    /** @param array<string, string> $messages */
    public static function store(Request $request, string $url, array $messages, ?string $bag = null): void
    {
        $selection = self::selection($request);
        $selection['bag'] = $bag ?? $selection['bag'];
        if ($selection['bag'] === '') {
            $selection['bag'] = null;
        }
        $session = $request->getSession();
        /** @var array<string, array> $pending */
        $pending = $session->get(self::KEY, []);
        // Interrupted redirects never pull their bag. Bound retention across all pages.
        $key = self::key($request, $url, $selection['bag']);
        unset($pending[$key]);
        $pending[$key] = [
            'expires' => time() + self::LIFETIME,
            'selection' => $selection,
            'messages' => $messages,
        ];
        $session->set(self::KEY, array_slice($pending, -self::MAX_PENDING, preserve_keys: true));
    }

    /** @return array<string, string|array<string, string>>|null */
    public static function pull(Request $request, string $url, bool $partial): ?array
    {
        if ($request->headers->get('X-Inertia') !== 'true' || !$request->isMethod('GET')) {
            return null;
        }
        $session = $request->getSession();
        /**
         * @var array<string, array{
         *     expires: int,
         *     selection: array{component: ?string, only: ?string, except: ?string, bag: ?string},
         *     messages: array<string, string>
         * }> $pending
         */
        $pending = $session->get(self::KEY, []);
        $selection = self::selection($request);
        $bag = $selection['bag'];
        $key = self::key($request, $url, $bag);
        $entry = $pending[$key] ?? null;
        if ($entry === null || $partial && $entry['selection'] !== $selection) {
            return null;
        }
        unset($pending[$key]);
        if ($pending) {
            $session->set(self::KEY, $pending);
        } else {
            $session->remove(self::KEY);
        }
        if ($entry['expires'] <= time()) {
            return null;
        }

        return $bag !== null ? [$bag => $entry['messages']] : $entry['messages'];
    }

    private static function key(Request $request, string $url, ?string $bag): string
    {
        return implode("\0", [$url, $bag ?? '', $request->headers->get('X-Liaison-Submission') ?? '']);
    }

    /** @return array{component: ?string, only: ?string, except: ?string, bag: ?string} */
    private static function selection(Request $request): array
    {
        $bag = $request->headers->get('X-Inertia-Error-Bag');

        return [
            'component' => $request->headers->get('X-Inertia-Partial-Component'),
            'only' => $request->headers->get('X-Inertia-Partial-Data'),
            'except' => $request->headers->get('X-Inertia-Partial-Except'),
            'bag' => $bag === '' ? null : $bag,
        ];
    }
}
