<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation\Catalog;

use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class View
{
    public function __construct(
        #[SerializedName('Comparison')]
        public string $label,
    ) {}
}
