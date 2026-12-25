<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final readonly class LoginEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {}

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if ($request->getRequestFormat() === 'json') {
            return new JsonResponse(['message' => 'Sign in required.'], Response::HTTP_UNAUTHORIZED, [
                'X-Session-Required' => 'true',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return new RedirectResponse($this->urls->generate('login'));
    }
}
