<?php

declare(strict_types=1);

namespace App\Security;

use Kuleuven\Liaison\Liaison;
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
        private Liaison $liaison,
    ) {}

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if ($request->getRequestFormat() === 'json') {
            return new JsonResponse(['message' => 'Sign in required.'], Response::HTTP_UNAUTHORIZED);
        }

        $login = $this->urls->generate('login');
        if ($request->attributes->getBoolean('_liaison') && $request->headers->has('X-Inertia')) {
            return $this->liaison->location($login);
        }

        return new RedirectResponse($login);
    }
}
