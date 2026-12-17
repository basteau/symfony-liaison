<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Runtime;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/** @internal */
final readonly class DocumentRenderer
{
    public function __construct(
        private Environment $twig,
        private CsrfTokenManagerInterface $csrf,
        private SsrRenderer $renderer,
        private DocumentOptions $options,
        private AssetVersion $assets = new AssetVersion(),
    ) {}

    /** @param array<string, mixed> $page */
    public function render(Request $request, array $page, bool $main, ?bool $ssr): Response
    {
        $render = ($ssr ?? $this->options->ssrEnabled) && $main && $request->isMethod('GET');
        return new Response($this->twig->render($this->options->template, [
            'page' => $page,
            'assets' => $this->assets->files($request->getBasePath()),
            'ssr' => $render ? $this->renderer->render($page) : null,
            'doubleSubmit' => $this->options->doubleSubmit,
            'csrf' => $this->csrf->getToken($this->options->csrfId)->getValue(),
        ]));
    }
}
