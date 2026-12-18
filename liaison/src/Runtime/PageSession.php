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

        $errors = PendingErrors::pull($request, $page['url'], partial: $props->partial);
        if ($errors !== null) {
            $page['props']['errors'] = $errors;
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
