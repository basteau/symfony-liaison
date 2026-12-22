<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;

/** @internal Return validation errors once, to the visit that follows the form redirect. */
final class PendingErrors
{
    private const KEY = '_liaison.errors';

    /** @param array<string, string> $messages */
    public static function store(Request $request, string $url, array $messages): void
    {
        $selection = self::selection($request);
        $bag = $selection['bag'];
        $request->getSession()->set(self::KEY, [
            'url' => $url,
            'selection' => $selection,
            'messages' => $bag ? [$bag => $messages] : $messages,
        ]);
    }

    /** @return array<string, string|array<string, string>>|null */
    public static function pull(Request $request, string $url, bool $partial): ?array
    {
        $session = $request->getSession();
        /**
         * @var array{
         *     url: string,
         *     selection: array{component: ?string, only: ?string, except: ?string, bag: ?string},
         *     messages: array<string, string|array<string, string>>
         * }|null $pending
         */
        $pending = $session->get(self::KEY);
        if (!is_array($pending) || $pending['url'] !== $url) {
            return null;
        }

        // A poll may race the redirect. Document reloads have no Inertia headers.
        if ($request->headers->get('X-Inertia') === 'true') {
            $selection = self::selection($request);
            $matches = $partial
                ? $pending['selection'] === $selection
                : $pending['selection']['bag'] === $selection['bag'];
            if (!$matches) {
                return null;
            }
        }

        $session->remove(self::KEY);
        return $pending['messages'];
    }

    /** @return array{component: ?string, only: ?string, except: ?string, bag: ?string} */
    private static function selection(Request $request): array
    {
        return [
            'component' => $request->headers->get('X-Inertia-Partial-Component'),
            'only' => $request->headers->get('X-Inertia-Partial-Data'),
            'except' => $request->headers->get('X-Inertia-Partial-Except'),
            'bag' => $request->headers->get('X-Inertia-Error-Bag'),
        ];
    }
}
