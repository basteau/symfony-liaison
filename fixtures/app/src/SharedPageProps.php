<?php

declare(strict_types=1);

namespace App;

use Kuleuven\Liaison\SharedProps;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

final readonly class SharedPageProps implements SharedProps
{
    public function __construct(
        private Security $security,
    ) {}

    public function share(Request $request): array
    {
        return [
            'viewer' => fn(): ?string => $this->security->getUser()?->getUserIdentifier(),
        ];
    }
}
