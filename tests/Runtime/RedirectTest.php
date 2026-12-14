<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Runtime\RedirectSubscriber;
use Kuleuven\Liaison\Runtime\RouteKind;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RedirectTest extends TestCase
{
    public function testFragmentSurvivesAnInertiaRedirect(): void
    {
        $request = Request::create('/rename', 'PATCH');
        $request->attributes->set(RouteKind::class, RouteKind::Action);
        $request->headers->set('X-Inertia', 'true');
        $response = $this->redirect($request, '/projects/42#activity');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('/projects/42#activity', $response->headers->get('X-Inertia-Redirect'));
        self::assertFalse($response->headers->has('Location'));
        self::assertSame(303, $this->redirect($request, '/projects/42')->getStatusCode());
    }

    public function testPrefetchKeepsTheOriginalRedirect(): void
    {
        $request = Request::create('/projects');
        $request->attributes->set(RouteKind::class, RouteKind::Page);
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('Purpose', 'prefetch');
        $response = $this->redirect($request, '/projects/42#activity');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/projects/42#activity', $response->headers->get('Location'));
    }

    private function redirect(Request $request, string $url): RedirectResponse
    {
        $response = new RedirectResponse($url);
        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );
        RedirectSubscriber::onResponse($event);

        return $response;
    }
}
