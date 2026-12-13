<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RenameProject;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class HostController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('project_index');
    }

    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentication): Response
    {
        return $this->render('login.html.twig', [
            'failed' => $authentication->getLastAuthenticationError() !== null,
        ]);
    }

    #[Route('/legacy', name: 'legacy', methods: ['GET'])]
    public function legacy(): Response
    {
        return $this->render('legacy.html.twig');
    }

    #[Route('/legacy', name: 'legacy_notice', methods: ['POST'])]
    #[IsCsrfTokenValid('submit', tokenKey: '_token')]
    public function notice(): Response
    {
        $this->addFlash('notice', 'A Twig message.');

        return $this->redirectToRoute('legacy');
    }

    #[Route('/api/legacy', name: 'legacy_api', methods: ['POST'], format: 'json')]
    public function api(#[MapRequestPayload] RenameProject $input): JsonResponse
    {
        return new JsonResponse(['name' => $input->name]);
    }
}
