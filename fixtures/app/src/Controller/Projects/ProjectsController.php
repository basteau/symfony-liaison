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
use Kuleuven\Liaison\Liaison;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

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
            'activity' => $liaison->defer(fn(): ActivityList => $projects->activity($id)),
        ]);
    }

    #[Route('/projects/{id}/rename', name: 'project_rename', methods: ['POST'])]
    public function rename(string $id, #[MapRequestPayload] RenameProject $input, Projects $projects): RedirectResponse
    {
        $this->denyAccessUnlessGranted('ROLE_EDITOR');
        $projects->rename($id, $input->name);
        $this->addFlash('liaison', ['saved' => true]);

        return $this->redirectToRoute('project_show', ['id' => $id]);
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
