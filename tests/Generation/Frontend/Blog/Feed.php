<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation\Frontend\Blog;

use Kuleuven\Liaison\Tests\Generation\Post as Article;

final readonly class Feed
{
    /** @param list<Article> $posts */
    public function __construct(
        public array $posts,
    ) {}
}
