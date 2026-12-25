<?php

declare(strict_types=1);

namespace App\Controller\Projects;

use App\Dto\Frontend\ActivityList;
use App\Dto\Preferences;
use App\Dto\RenameProject;
use App\Dto\SearchProjects;
use App\Dto\SearchResults;
use App\Dto\UpdatePreferences;
use App\Projects;
use Basteau\Liaison\Liaison;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Constraints as Assert;

final class ProjectsController extends AbstractController
{
    #[Route('/about', name: 'about', methods: ['GET'])]
    public function about(Liaison $liaison): Response
    {
        return $liaison->render('About', ssr: false);
    }

    #[Route('/projects', name: 'project_index', methods: ['GET'])]
    public function index(#[CurrentUser] UserInterface $user, Projects $projects, Liaison $liaison): Response
    {
        return $liaison->render('Projects/Index', [
            'projects' => $projects->all(),
            'compact' => fn(): bool => $projects->isCompact($user->getUserIdentifier()),
        ]);
    }

    #[Route('/projects/{id}', name: 'project_show', methods: ['GET'])]
    public function show(string $id, Projects $projects, Liaison $liaison): Response
    {
        $project = $projects->visibleProject($id);

        return $liaison->render('Projects/Show', [
            'project' => $project,
            'cover' => fn(): ?string => $projects->cover($id),
            'activity' => $liaison->defer(fn(): ActivityList => $projects->activity($id)),
        ]);
    }

    #[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
    public function rename(
        string $id,
        #[MapRequestPayload]
        RenameProject $input,
        #[MapUploadedFile(new Assert\Image(maxSize: '200k'))]
        ?UploadedFile $cover,
        Projects $projects,
    ): RedirectResponse {
        if (!$this->isGranted('ROLE_EDITOR')) {
            throw new AccessDeniedHttpException(headers: ['X-Project-Denial' => 'permission']);
        }
        $projects->rename($id, $input->name);
        if ($cover) {
            $projects->saveCover($id, $cover);
        }
        $this->addFlash('liaison', ['saved' => true]);

        return $this->redirectToRoute('project_show', ['id' => $id]);
    }

    #[Route('/sign-out', name: 'sign_out', methods: ['POST'], format: 'json')]
    public function signOut(Security $security): void
    {
        // Liaison already checked the CSRF token.
        $security->logout(validateCsrfToken: false);
    }

    #[Route('/data/projects', name: 'project_search', methods: ['GET'], format: 'json')]
    public function search(
        Projects $projects,
        #[MapQueryString(validationFailedStatusCode: 422)]
        SearchProjects $query = new SearchProjects(),
    ): SearchResults {
        return $projects->searchVisible($query);
    }

    #[Route('/data/preferences', name: 'update_preferences', methods: ['PATCH'], format: 'json')]
    public function updatePreferences(
        #[CurrentUser]
        UserInterface $user,
        #[MapRequestPayload]
        UpdatePreferences $input,
        Projects $projects,
    ): Preferences {
        return $projects->savePreferences($user->getUserIdentifier(), $input->compact);
    }
}
