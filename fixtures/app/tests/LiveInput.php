<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class LiveInput
{
    /** @param list<LiveMember> $members */
    public function __construct(
        #[Assert\NotBlank(message: 'Enter a name.', normalizer: 'trim')]
        public string $name,
        public int $seats,
        #[SerializedName('start_date')]
        #[Assert\GreaterThan('2026-01-01', message: 'Choose a later date.')]
        public ?\DateTimeImmutable $startsAt,
        #[Assert\Valid]
        public array $members = [],
        #[Assert\IsTrue(message: 'Accept the terms.')]
        public bool $terms = true,
        #[Assert\NotNull(message: 'Choose a rating.')]
        #[Assert\Range(max: 5, notInRangeMessage: 'At most five.', maxMessage: 'At most five.')]
        public ?int $rating = 1,
    ) {}
}

final readonly class LiveMember
{
    public function __construct(
        #[SerializedName('email')]
        #[Assert\Email(message: 'Enter an email address.')]
        public string $emailAddress,
        public int $age,
    ) {}
}
