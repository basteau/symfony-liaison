<?php

declare(strict_types=1);

namespace App\Tests;

use Kuleuven\Liaison\Test\PageAssertions;
use Symfony\Component\Filesystem\Filesystem;

final class ErrorPageTest extends FixtureTestCase
{
    use PageAssertions;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Without debug mode, Symfony keeps using a container from an earlier run.
        (new Filesystem())->remove(dirname(__DIR__) . '/var/cache/test');
    }

    public function testFailedPageLoadsShowTheErrorPageOutsideDebugMode(): void
    {
        $client = self::signIn(debug: false);
        $client->request('GET', '/projects/unknown');
        self::assertResponseStatusCodeSame(404);
        self::assertPage($client->getResponse(), 'Error', ['status' => 404, 'viewer' => 'alice']);

        $client->request('GET', '/missing', server: self::VISIT);
        self::assertResponseStatusCodeSame(404);
        self::assertPage($client->getResponse(), 'Error', ['status' => 404]);

        $client->request('GET', '/edge/broken');
        self::assertResponseStatusCodeSame(500);
        self::assertPage($client->getResponse(), 'Error', ['status' => 500]);
        self::assertStringNotContainsString('Database offline', (string) $client->getResponse()->getContent());
    }

    public function testOtherFailuresKeepSymfonysResponse(): void
    {
        $client = self::signIn(debug: false);
        $partial = ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show', 'HTTP_X_INERTIA_PARTIAL_DATA' => 'project'];
        foreach ([
            ['GET', '/missing', [], 404],
            ['GET', '/edge/broken', self::VISIT + $partial, 500],
            ['POST', self::RENAME, self::VISIT, 403],
        ] as [$method, $url, $server, $status]) {
            $client->request($method, $url, server: $server);
            self::assertResponseStatusCodeSame($status);
            self::assertFalse($client->getResponse()->headers->has('X-Inertia'));
            self::assertStringNotContainsString('data-page', (string) $client->getResponse()->getContent());
        }
    }

    public function testAFailingDeferredPropIsRescued(): void
    {
        $client = self::signIn();
        $client->request(
            'GET',
            '/edge/broken',
            server: self::VISIT
            + [
                'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show',
                'HTTP_X_INERTIA_PARTIAL_DATA' => 'activity',
            ],
        );
        self::assertResponseIsSuccessful();
        self::assertSame(['activity'], self::page($client->getResponse())['rescuedProps'] ?? null);
    }
}
