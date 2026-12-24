<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ValidationInput
{
    /** @param list<ValidationContact> $members */
    public function __construct(
        #[SerializedName('team_members')]
        #[Assert\Valid]
        public array $members,
    ) {}
}

final readonly class ValidationContact
{
    public function __construct(
        #[SerializedName('email')]
        #[Assert\NotBlank(message: 'Enter an email address.')]
        public string $emailAddress,
    ) {}
}
