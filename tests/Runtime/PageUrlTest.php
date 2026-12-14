<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Runtime\PageUrl;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

final class PageUrlTest extends TestCase
{
    public function testPublicUrlPreservesTrustedPrefixAndRawQuery(): void
    {
        $proxies = Request::getTrustedProxies();
        /** @var int-mask-of<Request::HEADER_*> $headers */
        $headers = Request::getTrustedHeaderSet();
        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_PREFIX);
        try {
            $request = Request::create('/projects/42?z=last&a=first%20value');
            $request->headers->set('X-Forwarded-Prefix', '/portal');
            self::assertSame('/portal/projects/42?z=last&a=first%20value', PageUrl::current($request));
        } finally {
            Request::setTrustedProxies($proxies, $headers);
        }
    }

    public function testBackTargetMustBeALocalPageSupportingGet(): void
    {
        $routes = new RouteCollection();
        $routes->add('show', new Route('/projects', ['_liaison' => true], methods: ['GET']));
        $routes->add('rename', new Route('/rename', ['_liaison' => true], methods: ['POST']));
        $routes->add('login', new Route('/login', methods: ['GET']));
        $context = new RequestContext(method: 'POST');
        $matcher = new UrlMatcher($routes, $context);
        $router = $this->createStub(RouterInterface::class);
        $router->method('getContext')->willReturnCallback($matcher->getContext(...));
        $router->method('setContext')->willReturnCallback($matcher->setContext(...));
        $router->method('match')->willReturnCallback($matcher->match(...));

        $request = Request::create('https://example.test/rename', 'POST');
        foreach (['/rename', '/login', '//other.test/projects', 'https://other.test/projects'] as $referrer) {
            $request->headers->set('Referer', $referrer);
            self::assertNull(PageUrl::referrer($request, $router));
        }
        $request->headers->set('Referer', 'https://example.test/projects?tab=overview');
        self::assertSame('/projects?tab=overview', PageUrl::referrer($request, $router));
        self::assertSame($context, $matcher->getContext());
    }
}
