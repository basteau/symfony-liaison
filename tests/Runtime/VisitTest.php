<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Runtime\VisitSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class VisitTest extends TestCase
{
    /** @return iterable<string, array{string, string, int, string}> */
    public static function redirects(): iterable
    {
        yield 'local GET' => ['GET', '/projects', 302, 'Location'];
        yield 'local POST' => ['POST', '/projects', 302, 'Location'];
        // Browsers repeat these methods on a 302.
        yield 'local PATCH' => ['PATCH', '/projects', 303, 'Location'];
        yield 'local DELETE' => ['DELETE', 'https://app.test:8443/projects', 303, 'Location'];
        yield 'fragment' => ['PATCH', '/projects/42#activity', 409, 'X-Inertia-Redirect'];
        yield 'other host' => ['POST', 'https://pay.test:8443/start#card', 409, 'X-Inertia-Location'];
        yield 'other scheme' => ['GET', 'http://app.test:8443/projects', 409, 'X-Inertia-Location'];
        yield 'other port' => ['GET', 'https://app.test/projects', 409, 'X-Inertia-Location'];
        yield 'protocol relative' => ['GET', '//pay.test:8443/start', 409, 'X-Inertia-Location'];
    }

    #[DataProvider('redirects')]
    public function testInertiaCanFollowEveryRedirect(string $method, string $url, int $status, string $header): void
    {
        $response = $this->redirect($method, $url, ['X-Inertia' => 'true']);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($url, $response->headers->get($header));
        self::assertSame($header === 'Location', $response->headers->has('Location'));
    }

    public function testPrefetchesAndOrdinaryRequestsKeepTheOriginalRedirect(): void
    {
        foreach ([['X-Inertia' => 'true', 'Purpose' => 'prefetch'], []] as $headers) {
            $response = $this->redirect('GET', 'https://pay.test/start#card', $headers);
            self::assertSame(302, $response->getStatusCode());
            self::assertSame('https://pay.test/start#card', $response->headers->get('Location'));
        }
    }

    /** @param array<string, string> $headers */
    private function redirect(string $method, string $url, array $headers): RedirectResponse
    {
        $request = Request::create('https://app.test:8443/rename', $method);
        $request->headers->add($headers);
        $response = new RedirectResponse($url);
        VisitSubscriber::onResponse(
            new ResponseEvent(
                $this->createStub(HttpKernelInterface::class),
                $request,
                HttpKernelInterface::MAIN_REQUEST,
                $response,
            ),
        );

        return $response;
    }
}
