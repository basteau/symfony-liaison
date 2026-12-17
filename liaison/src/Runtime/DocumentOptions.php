<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

/** @internal */
final readonly class DocumentOptions
{
    public function __construct(
        public string $csrfId = 'submit',
        public string $template = '@Liaison/app.html.twig',
        public bool $ssrEnabled = false,
        public bool $doubleSubmit = false,
    ) {}
}
