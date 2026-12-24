<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation\Frontend\Blog;

use Basteau\Liaison\Tests\Generation\Post as Article;

final readonly class Feed
{
    /** @param list<Article> $posts */
    public function __construct(
        public array $posts,
    ) {}
}
