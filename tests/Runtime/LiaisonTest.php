<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Liaison;
use Basteau\Liaison\Runtime\AssetVersion;
use Basteau\Liaison\Runtime\DocumentRenderer;
use Basteau\Liaison\Runtime\SsrRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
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
            'build' => '',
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
        yield 'missing bootstrap' => [200, '{"build":"", "head": [], "body": "<div>Oops</div>"}'];
        yield 'stale build' => [200, '{"build":"old", "head": [], "body": "<script data-page=app></script>"}'];
    }

    #[DataProvider('failedRenders')]
    public function testSsrFailureLogsAnErrorAndFallsBackToEscapedBrowserBootstrap(int $code, string $body): void
    {
        $http = new MockHttpClient(new MockResponse($body, ['http_code' => $code]));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $liaison = $this->liaison(Request::create('/about'), $http, true, $logger);
        $html = $liaison->render('About', ['title' => '</script><b>unsafe</b>'])->getContent();

        self::assertIsString($html);
        self::assertStringContainsString('<div id="app"></div>', $html);
        self::assertStringNotContainsString('<b>unsafe</b>', $html);
        self::assertStringContainsString('unsafe', $html);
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
        self::assertStringContainsString('"encryptHistory":false', (string) $response->getContent());

        $request->headers->set('X-Inertia-Partial-Component', 'About');
        $request->headers->set('X-Inertia-Partial-Data', 'missing');
        $partial = $liaison->render('About', ['title' => 'About']);
        self::assertSame($response->getContent(), $partial->getContent());
    }

    private function liaison(
        Request $request,
        MockHttpClient $http,
        bool $ssrEnabled,
        ?LoggerInterface $logger = null,
    ): Liaison {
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
                new SsrRenderer('http://localhost:13714', $http, $logger),
                new AssetVersion(),
                'submit',
                ssrEnabled: $ssrEnabled,
            ),
        );
    }
}
