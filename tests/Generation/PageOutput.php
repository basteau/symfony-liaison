<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation;

use SensitiveParameter;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class PageOutput
{
    public function __construct(
        #[SerializedName('display_name')]
        public string $displayName,
        #[Ignore]
        #[SensitiveParameter]
        public string $secret,
    ) {}
}
