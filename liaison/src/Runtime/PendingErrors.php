<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;

/** @internal Return validation errors once, to the visit that follows the form redirect. */
final class PendingErrors
{
    private const KEY = '_liaison.errors';

    /** @param array<string, string> $messages */
    public static function store(Request $request, string $url, array $messages, ?string $bag = null): void
    {
        $selection = self::selection($request);
        $selection['bag'] = $bag ?? $selection['bag'];
        if ($selection['bag'] === '') {
            $selection['bag'] = null;
        }
        $session = $request->getSession();
        /** @var array<string, array<string, array>> $pending */
        $pending = $session->get(self::KEY, []);
        // Replace only this form's errors, not another form's pending redirect.
        unset($pending[$url][$selection['bag'] ?? '']);
        $pending[$url][$selection['bag'] ?? ''] = [
            'selection' => $selection,
            'messages' => $messages,
        ];
        $session->set(self::KEY, $pending);
    }

    /** @return array<string, string|array<string, string>>|null */
    public static function pull(Request $request, string $url, bool $partial): ?array
    {
        $session = $request->getSession();
        /**
         * @var array<string, array<string, array{
         *     selection: array{component: ?string, only: ?string, except: ?string, bag: ?string},
         *     messages: array<string, string>
         * }>> $pending
         */
        $pending = $session->get(self::KEY, []);
        foreach (array_reverse($pending[$url] ?? [], true) as $key => $entry) {
            // A poll may race the redirect. Document reloads have no Inertia headers.
            if ($request->headers->get('X-Inertia') === 'true') {
                $selection = self::selection($request);
                $matches = $partial
                    ? $entry['selection'] === $selection
                    : $entry['selection']['bag'] === $selection['bag'];
                if (!$matches) {
                    continue;
                }
            }

            unset($pending[$url][$key]);
            if (!$pending[$url]) {
                unset($pending[$url]);
            }
            if ($pending) {
                $session->set(self::KEY, $pending);
            } else {
                $session->remove(self::KEY);
            }
            $bag = $entry['selection']['bag'];

            return $bag !== null ? [$bag => $entry['messages']] : $entry['messages'];
        }

        return null;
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
