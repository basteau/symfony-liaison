<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/** @internal Consume validation errors and flash only on the visit that owns them. */
final class PageSession
{
    /**
     * @param array{props:array<string,mixed>,url:string,...<string,mixed>} $page
     * @return array<string, mixed>
     */
    public static function apply(
        Request $request,
        array $page,
        PageProps $props,
        NormalizerInterface $serializer,
    ): array {
        if (
            $request->isMethod('HEAD')
            || $request->headers->get('Purpose') === 'prefetch'
            || $request->attributes->getBoolean('_stateless')
            || !$request->hasSession()
        ) {
            return $page;
        }

        $session = $request->getSession();
        if (!$session->isStarted() && !$request->hasPreviousSession()) {
            return $page;
        }

        $pending = $session->get('_liaison.errors');
        // A poll or live refresh may race the redirect that owns the validation errors.
        if (
            is_array($pending)
            && $pending['url'] === $page['url']
            && $props->acceptsErrors($request, $pending['selection'] ?? null)
        ) {
            $session->remove('_liaison.errors');
            $page['props']['errors'] = $pending['messages'];
        }

        // A deferred reload preserves the client's current flash. Leave new messages for the next visit.
        if (!$props->partial && $session instanceof FlashBagAwareSessionInterface) {
            $flash = [];
            foreach ($session->getFlashBag()->get('liaison') as $message) {
                $flash = array_replace($flash, is_array($message) ? $message : ['message' => $message]);
            }
            if ($flash) {
                $page['flash'] = $serializer->normalize($flash, 'json');
            }
        }

        return $page;
    }
}
