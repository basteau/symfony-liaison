<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\RenameProject;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Routes that only the test environment loads. */
#[Route('/edge', defaults: ['_liaison' => true])]
final class EdgeController
{
    #[Route('/opaque', methods: ['POST', 'DELETE'])]
    public function opaque(#[MapRequestPayload] RenameProject $input): Response
    {
        return new RedirectResponse('/legacy');
    }

    #[Route('/team', methods: ['POST'], format: 'json')]
    public function team(#[MapRequestPayload] TeamInput $input): TeamInput
    {
        return new TeamInput(array_map(
            static fn(RenameProject $member): RenameProject => new RenameProject(strtoupper($member->name)),
            $input->members,
        ));
    }
}
