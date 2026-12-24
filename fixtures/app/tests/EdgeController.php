<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\RenameProject;
use Kuleuven\Liaison\Liaison;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

/** Routes that only the test environment loads. */
#[Route('/edge', defaults: ['_liaison' => true])]
final class EdgeController
{
    #[Route('/opaque', methods: ['POST', 'DELETE'])]
    public function opaque(#[MapRequestPayload] RenameProject $input): Response
    {
        return new RedirectResponse('/legacy');
    }

    #[Route('/broken', methods: ['GET'])]
    public function broken(Liaison $liaison): Response
    {
        return $liaison->render('Projects/Show', [
            'activity' => $liaison->defer(static fn() => throw new \RuntimeException('Service offline')),
            'project' => static fn() => throw new \RuntimeException('Database offline'),
        ]);
    }

    #[Route('/ping', methods: ['POST'], format: 'json')]
    public function ping(): void {}

    #[Route('/photo', methods: ['POST'])]
    public function photo(
        #[MapRequestPayload]
        RenameProject $input,
        #[MapUploadedFile(new Assert\Image(mimeTypesMessage: 'Choose an image.'))]
        ?UploadedFile $photo,
    ): RedirectResponse {
        return new RedirectResponse('/projects?name=' . $input->name . '&size=' . ($photo?->getSize() ?? 0));
    }

    #[Route('/team', methods: ['POST'], format: 'json')]
    public function team(#[MapRequestPayload] TeamInput $input): TeamInput
    {
        $upper = static fn(RenameProject $member): RenameProject => new RenameProject(strtoupper($member->name));

        return new TeamInput(array_map($upper, $input->members), array_map($upper, $input->roles), $input->due);
    }

    #[Route('/validation', methods: ['POST'])]
    #[Route('/validation.json', methods: ['POST'], format: 'json')]
    public function validation(#[MapRequestPayload] ValidationInput $input): Response
    {
        return new RedirectResponse('/projects');
    }
}
