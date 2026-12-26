<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\RenameProject;
use Basteau\Liaison\Liaison;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

/** Routes that only the test environment loads. */
#[Route('/edge', defaults: ['_liaison' => true])]
final class EdgeController
{
    #[Route('/opaque', options: ['expose' => false], methods: ['POST', 'DELETE'])]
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

    #[Route('/live', options: ['expose' => false], methods: ['POST'])]
    #[Route('/live.json', options: ['expose' => false], methods: ['POST'], format: 'json')]
    #[IsGranted('ROLE_EDITOR')]
    public function live(
        #[MapRequestPayload]
        LiveInput $input,
        #[MapUploadedFile(new Assert\Image(mimeTypesMessage: 'Choose an image.'))]
        UploadedFile $photo,
    ): never {
        throw new \LogicException('A validation request must not run the action.');
    }

    #[Route('/ping', methods: ['POST'], format: 'json')]
    public function ping(): void {}

    /** @return array{string, ?float, int, bool} */
    #[Route('/query', methods: ['GET'], format: 'json')]
    public function query(
        #[MapQueryParameter(name: 'sort-by')]
        SortOrder $order,
        #[MapQueryParameter]
        ?float $score,
        #[MapQueryParameter]
        int $page = 1,
        #[MapQueryParameter]
        bool $active = true,
    ): array {
        return [$order->value, $score, $page, $active];
    }

    #[Route('/filter', methods: ['GET'], format: 'json')]
    public function filter(#[MapQueryString(key: 'filter')] ?RenameProject $filter): ?RenameProject
    {
        return $filter;
    }

    #[Route('/batch', methods: ['POST'], format: 'json')]
    public function batch(#[MapRequestPayload(type: ValidationInput::class)] array $items): int
    {
        return count($items);
    }

    #[Route('/default', methods: ['POST'], format: 'json')]
    public function fallback(#[MapRequestPayload] RenameProject $input = new RenameProject('default')): RenameProject
    {
        return $input;
    }

    #[Route('/nullable', methods: ['POST'], format: 'json')]
    public function nullable(#[MapRequestPayload] ?RenameProject $input): ?RenameProject
    {
        return $input;
    }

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

    #[Route('/validation', options: ['expose' => false], methods: ['POST'])]
    #[Route('/validation.json', options: ['expose' => false], methods: ['POST'], format: 'json')]
    public function validation(#[MapRequestPayload] ValidationInput $input): Response
    {
        return new RedirectResponse('/projects');
    }
}

enum SortOrder: string
{
    case Ascending = 'asc';
    case Descending = 'desc';
}
