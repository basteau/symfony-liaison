<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;

/** Development-only route used to verify elimination of unused route definitions. */
final class MigrationProbe
{
    public function __invoke(): Response
    {
        return new Response('liaison-unused-route-marker');
    }
}
