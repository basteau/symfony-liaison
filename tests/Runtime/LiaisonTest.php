<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Liaison;
use Kuleuven\Liaison\Runtime\DocumentOptions;
use Kuleuven\Liaison\Runtime\DocumentRenderer;
use Kuleuven\Liaison\Runtime\SsrRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\Serializer;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class LiaisonTest extends TestCase
{
    /** @return iterable<string, array{bool, ?bool, bool}> */
    public static function modes(): iterable
    {
        yield 'default to browser' => [false, null, false];
        yield 'enable for one page' => [false, true, true];
        yield 'inherit server rendering' => [true, null, true];
        yield 'disable for one page' => [true, false, false];
    }

    #[DataProvider('modes')]
    public function testDocumentUsesOneBootstrapAndHonorsRenderMode(
        bool $default,
        ?bool $override,
        bool $expected,
    ): void {
        $body = '<script data-page="app" type="application/json">{}</script><div id="app">Rendered</div>';
        $http = new MockHttpClient(new MockResponse(json_encode([
            'head' => ['<title>Page</title>'],
            'body' => $body,
        ], JSON_THROW_ON_ERROR)));
        $liaison = $this->liaison(Request::create('/about'), $http, $default);
        $html = $liaison->render('About', ssr: $override)->getContent();

        self::assertIsString($html);
        self::assertSame(1, substr_count($html, 'data-page="app"'));
        self::assertSame(1, substr_count($html, 'id="app"'));
        self::assertSame($expected, str_contains($html, 'Rendered'));
        self::assertStringContainsString($expected ? '<title>Page</title>' : '<title>localhost</title>', $html);
        self::assertSame(1, substr_count($html, '<title>'));
        self::assertSame((int) $expected, $http->getRequestsCount());
    }

    /** @return iterable<string, array{int, string}> */
    public static function failedRenders(): iterable
    {
        yield 'offline' => [503, ''];
        yield 'missing bootstrap' => [200, '{"head": [], "body": "<div>Oops</div>"}'];
    }

    #[DataProvider('failedRenders')]
    public function testSsrFailureFallsBackToEscapedBrowserBootstrap(int $code, string $body): void
    {
        $http = new MockHttpClient(new MockResponse($body, ['http_code' => $code]));
        $liaison = $this->liaison(Request::create('/about'), $http, true);
        $html = $liaison->render('About', ['title' => '</script><b>unsafe</b>'])->getContent();

        self::assertIsString($html);
        self::assertStringContainsString('<div id="app"></div>', $html);
        self::assertStringNotContainsString('<b>unsafe</b>', $html);
        self::assertStringContainsString('unsafe', $html);
    }

    public function testLivePropsKeepListenersOnDeferredAndPartialVisits(): void
    {
        $request = Request::create('/projects/42');
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('X-Inertia-Version', ':en');
        $liaison = $this->liaison($request, new MockHttpClient(), false);
        $loads = 0;
        $activity = $liaison->defer(static function () use (&$loads): int {
            return ++$loads;
        });
        $props = [
            'activity' => $liaison->live($activity, 'projects.42', 'renamed'),
            'count' => $liaison->live(static fn(): int => 3, 'projects', 'added', type: 'public'),
        ];
        $render = static function () use ($liaison, $props): array {
            /** @var array{props:array<string, mixed>,liveProps:array<string,array{listeners:list<array{channel:array{type:string}}> }>, deferredProps?:array} $response */
            $response = json_decode(
                (string) $liaison->render('Show', $props)->getContent(),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
            return $response;
        };
        $page = $render();
        self::assertSame(0, $loads);
        self::assertSame(3, $page['props']['count']);
        self::assertSame(['default' => ['activity']], $page['deferredProps']);
        self::assertSame(
            [
                'listeners' => [['channel' => ['name' => 'projects.42', 'type' => 'private'], 'events' => ['renamed']]],
            ],
            $page['liveProps']['activity'],
        );
        self::assertSame('public', $page['liveProps']['count']['listeners'][0]['channel']['type']);

        $request->headers->set('X-Inertia-Partial-Component', 'Show');
        $request->headers->set('X-Inertia-Partial-Data', 'activity');
        $partial = $render();
        self::assertSame(1, $partial['props']['activity']);
        self::assertSame(['activity' => $page['liveProps']['activity']], $partial['liveProps']);
        self::assertArrayNotHasKey('count', $partial['props']);
        self::assertArrayNotHasKey('deferredProps', $partial);
    }

    public function testVisitBypassesServerRenderingAndReturnsEmptyErrorsObject(): void
    {
        $request = Request::create('/about');
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('X-Inertia-Version', ':en');
        $http = new MockHttpClient();
        $liaison = $this->liaison($request, $http, true);
        $response = $liaison->render('About');

        self::assertSame(0, $http->getRequestsCount());
        self::assertSame('true', $response->headers->get('X-Inertia'));
        self::assertContains('X-Inertia', $response->getVary());
        self::assertStringContainsString('"errors":{}', (string) $response->getContent());

        $request->headers->set('X-Inertia-Partial-Component', 'About');
        $request->headers->set('X-Inertia-Partial-Data', 'missing');
        $partial = $liaison->render('About', ['title' => 'About']);
        self::assertSame($response->getContent(), $partial->getContent());
    }

    private function liaison(Request $request, MockHttpClient $http, bool $ssrEnabled): Liaison
    {
        $requests = new RequestStack();
        $requests->push($request);
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 2) . '/liaison/templates', 'Liaison');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('getToken')->willReturn(new CsrfToken('submit', 'csrf-token'));

        return new Liaison(
            $requests,
            new Serializer(defaultContext: [Serializer::EMPTY_ARRAY_AS_OBJECT => true]),
            new DocumentRenderer(
                $twig,
                $csrf,
                new SsrRenderer($http, url: 'http://localhost:13714'),
                new DocumentOptions('submit', ssrEnabled: $ssrEnabled),
            ),
        );
    }
}
