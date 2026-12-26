<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The contract of https://laravel.com/inertia/docs/devtools-protocol that the browser extension relies on.
 *
 * @phpstan-type Source array{file: string, line: int}
 * @phpstan-type Entry array{
 *   __meta: array<string, mixed>,
 *   http: array{
 *     requestHeaders: array<string, string>,
 *     requestBody: array{status: string, value: mixed},
 *     responseBody: array{status: string, value: array<string, mixed>},
 *   },
 *   props: array<string, array{renderSource: Source, shareSource: Source, ...}>,
 *   propValues: array<string, array<string, mixed>>,
 *   route: array{name: string, uri: string, actionSource: Source},
 *   renderSource: Source,
 *   componentPath: string,
 * }
 */
final class DevToolsTest extends FixtureTestCase
{
    public function testAnInitialPageAnnouncesItsEntry(): void
    {
        $client = self::signIn();
        $crawler = $client->request('GET', self::DETAIL, server: ['HTTP_COOKIE' => 'session=hidden']);
        $id = $client->getResponse()->headers->get('X-Inertia-Devtools-Id');
        $script = $crawler->filter('body script[data-inertia-devtools-id][type="application/json"]');
        self::assertSame(json_encode($id), $script->text());
        self::assertNull($script->attr('data-inertia-devtools-base-path'));

        // The extension reads entries before the user signs in as well.
        $client->getCookieJar()->clear();
        $entry = self::entry($client);
        self::assertSame($id, $entry['__meta']['id']);
        self::assertSame('initial', $entry['__meta']['requestType']);
        self::assertSame('Projects/Show', $entry['__meta']['component']);
        self::assertSame('http://localhost/projects/42', $entry['__meta']['url']);
        self::assertNull($entry['__meta']['batchId']);
        self::assertSame('[REDACTED]', $entry['http']['requestHeaders']['cookie']);
        self::assertSame('Orchard', $entry['propValues']['project']['name']);
        self::assertSame(['default' => ['activity']], $entry['http']['responseBody']['value']['deferredProps']);

        self::assertSame('/projects/{id}', $entry['route']['uri']);
        self::assertSame('project_show', $entry['route']['name']);
        self::assertStringContainsString('function show(', self::line($entry['route']['actionSource']));
        self::assertStringContainsString("render('Projects/Show'", self::line($entry['renderSource']));
        self::assertStringContainsString("'cover' =>", self::line($entry['props']['cover']['renderSource']));
        self::assertStringContainsString('SharedPageProps.php', $entry['props']['viewer']['shareSource']['file']);
        self::assertTrue($entry['props']['viewer']['shared']);
        self::assertArrayNotHasKey('activity', $entry['props']);
        self::assertFileExists($entry['componentPath']);
    }

    public function testFollowUpRequestsKeepTheirPlaceInTheTimeline(): void
    {
        $client = self::signIn();
        $partial = [
            'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show',
            'HTTP_X_INERTIA_PARTIAL_DATA' => 'activity',
            'HTTP_X_INERTIA_DEVTOOLS_PARENT' => 'root',
            'HTTP_X_INERTIA_DEVTOOLS_TAB' => 'tab',
            'HTTP_X_INERTIA_DEVTOOLS_VISIT' => 'visit',
        ];
        $client->request(
            'GET',
            '/edge/broken',
            server: self::VISIT + $partial + ['HTTP_X_INERTIA_DEVTOOLS_DEFERRED' => '1'],
        );
        self::assertResponseHeaderSame('X-Inertia-Devtools-Parent-Out', 'root');
        $entry = self::entry($client);
        self::assertSame(['deferred', 'root', 'tab', 'visit'], [
            $entry['__meta']['requestType'],
            $entry['__meta']['batchId'],
            $entry['__meta']['tabUuid'],
            $entry['__meta']['visitId'],
        ]);
        self::assertSame('defer', $entry['props']['activity']['inertiaType']);
        self::assertSame('default', $entry['props']['activity']['deferGroup']);
        self::assertTrue($entry['props']['activity']['rescued']);

        $client->request('GET', self::DETAIL, server: self::VISIT + $partial);
        self::assertSame('partial', self::entry($client)['__meta']['requestType']);

        $client->request('GET', self::DETAIL, server: self::VISIT);
        $headers = $client->getResponse()->headers;
        self::assertSame($headers->get('X-Inertia-Devtools-Id'), $headers->get('X-Inertia-Devtools-Parent-Out'));
        self::assertSame('navigate', self::entry($client)['__meta']['requestType']);

        // A prefetched page must not become the parent of the current page's requests.
        $client->request('GET', self::DETAIL, server: self::VISIT + $partial + ['HTTP_PURPOSE' => 'prefetch']);
        $headers = $client->getResponse()->headers;
        self::assertSame($headers->get('X-Inertia-Devtools-Id'), $headers->get('X-Inertia-Devtools-Parent-Out'));
    }

    public function testWritesRecordTheirInputWithoutSecrets(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + ['HTTP_X_LIAISON_PAGE' => self::DETAIL];
        $secrets = ['apiToken', 'newPassword'];
        $input = ['compact' => true, 'nested' => array_fill_keys($secrets, 'hidden')];
        $client->jsonRequest('PATCH', '/data/preferences', $input, $headers);
        $entry = self::entry($client);
        self::assertSame('http', $entry['__meta']['requestType']);
        self::assertNull($entry['__meta']['component']);
        self::assertSame(['compact' => true], $entry['http']['responseBody']['value']);
        self::assertSame(
            ['compact' => true, 'nested' => array_fill_keys($secrets, '[REDACTED]')],
            $entry['http']['requestBody']['value'],
        );
        self::assertSame('[REDACTED]', $entry['http']['requestHeaders']['x-csrf-token']);

        $file = new UploadedFile(__FILE__, 'notes.txt', 'text/plain', test: true);
        self::postMultipart($client, self::RENAME, ['name' => 'Oak'], $headers + self::VISIT, ['cover' => $file]);
        $entry = self::entry($client);
        self::assertSame(
            ['name' => 'Oak', 'cover' => 'notes.txt (text/plain)'],
            $entry['http']['requestBody']['value'],
        );
        self::assertSame(303, $entry['__meta']['status']);
        self::assertSame(self::DETAIL, $entry['__meta']['redirectLocation']);
    }

    public function testAnAppInASubdirectoryReportsItsPath(): void
    {
        $client = self::signIn();
        $server = ['SCRIPT_FILENAME' => '/srv/team/index.php', 'SCRIPT_NAME' => '/team/index.php'];
        $crawler = $client->request('GET', '/team/projects', server: $server);
        self::assertResponseHeaderSame('X-Inertia-Devtools-Base-Path', '/team');
        $id = (string) $client->getResponse()->headers->get('X-Inertia-Devtools-Id');
        self::assertSame(
            '/team',
            $crawler->filter('script[data-inertia-devtools-id]')->attr('data-inertia-devtools-base-path'),
        );
        $client->request('GET', "/team/_inertia/devtools/entries/$id", server: $server);
        self::assertResponseIsSuccessful();
    }

    public function testOnlyLiaisonRequestsInDebugModeAreRecorded(): void
    {
        $client = self::signIn();
        $client->request('GET', '/login');
        self::assertResponseNotHasHeader('X-Inertia-Devtools-Id');
        foreach (['unknown', 'abc123', '..%2Fcontainer'] as $id) {
            $client->request('GET', "/_inertia/devtools/entries/$id");
            self::assertResponseStatusCodeSame(404);
        }

        $client->request('GET', self::DETAIL);
        $id = (string) $client->getResponse()->headers->get('X-Inertia-Devtools-Id');
        self::ensureKernelShutdown();
        $client = self::signIn(debug: false);
        $client->request('GET', self::DETAIL);
        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('X-Inertia-Devtools-Id');
        self::assertStringNotContainsString('devtools', (string) $client->getResponse()->getContent());
        $client->request('GET', "/_inertia/devtools/entries/$id");
        self::assertResponseStatusCodeSame(404);
    }

    /** @return Entry The entry of the last response. */
    private static function entry(KernelBrowser $client): array
    {
        $id = (string) $client->getResponse()->headers->get('X-Inertia-Devtools-Id');
        $client->request('GET', "/_inertia/devtools/entries/$id");
        self::assertResponseIsSuccessful();

        /** @var Entry $entry */
        $entry = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $entry;
    }

    /** @param Source $source */
    private static function line(array $source): string
    {
        return explode("\n", (string) file_get_contents($source['file']))[$source['line'] - 1];
    }
}
