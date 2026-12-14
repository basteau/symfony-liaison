<?php

declare(strict_types=1);

namespace App\Tests;

use App\Projects;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MixedApplicationTest extends WebTestCase
{
    private const array VISIT = [
        'HTTP_X_INERTIA' => 'true',
        'HTTP_X_INERTIA_VERSION' => 'fixture-v1',
    ];
    private const string DETAIL = '/projects/42';
    private const string RENAME = '/projects/42/rename';

    protected function setUp(): void
    {
        parent::setUp();
        $database = dirname(__DIR__) . '/var/test-projects.sqlite';
        if (is_file($database)) {
            unlink($database);
        }
    }

    public function testFirewallChoosesTheCorrectLoginResponse(): void
    {
        $client = self::createClient();
        $client->request('GET', '/projects');
        self::assertResponseRedirects('/login');
        $client->request('GET', '/projects', server: self::VISIT);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('X-Inertia-Location', '/login');
        self::assertFalse($client->getResponse()->headers->has('X-Inertia'));

        $client->request('GET', '/data/projects');
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Sign in required.', self::payload($client)['message']);
    }

    public function testLegacyFlashAndApiAreIndependentOfLiaison(): void
    {
        $client = self::signIn();
        $client->request('GET', '/legacy', server: self::VISIT);
        self::assertSelectorTextSame('h1', 'Legacy page');
        self::assertFalse($client->getResponse()->headers->has('X-Inertia'));
        $client->submitForm('Add notice');
        self::assertResponseRedirects('/legacy');
        $client->request('GET', '/projects', server: self::VISIT);
        self::assertArrayNotHasKey('flash', self::payload($client));
        $client->request('GET', '/legacy');
        self::assertSelectorTextSame('[role="status"]', 'A Twig message.');

        $client->jsonRequest('POST', '/api/legacy', ['name' => ''], self::VISIT);
        self::assertResponseStatusCodeSame(422);
        self::assertFalse($client->getResponse()->headers->has('X-Inertia'));
        self::assertArrayNotHasKey('errors', self::payload($client));
        $client->jsonRequest('POST', '/api/legacy', ['name' => 'Twig']);
        self::assertSame(['name' => 'Twig'], self::payload($client));
    }

    public function testPageSelectionAndAssetRecovery(): void
    {
        $client = self::signIn();
        $crawler = $client->request('GET', self::DETAIL);
        self::assertSelectorCount(1, 'div#app');
        self::assertSelectorCount(1, 'script[type="application/json"][data-page="app"]');
        $page = json_decode($crawler->filter('script[data-page]')->text(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Projects/Show', $page['component']);
        self::assertSame('alice', $page['props']['viewer']);
        self::assertContains('viewer', $page['sharedProps']);
        self::assertSame(['id' => '42', 'name' => 'Orchard'], $page['props']['project']);
        self::assertArrayNotHasKey('activity', $page['props']);
        self::assertSame(['default' => ['activity']], $page['deferredProps']);
        self::assertSame(0, self::projects()->activityLoads());

        $client->request(
            'GET',
            self::DETAIL,
            server: self::VISIT
            + [
                'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show',
                'HTTP_X_INERTIA_PARTIAL_DATA' => 'activity',
            ],
        );
        self::assertResponseHeaderSame('X-Inertia', 'true');
        self::assertContains('X-Inertia', $client->getResponse()->getVary());
        self::assertSame(['Created project 42'], self::payload($client)['props']['activity']['items']);
        self::assertArrayNotHasKey('project', self::payload($client)['props']);
        self::assertArrayNotHasKey('viewer', self::payload($client)['props']);
        self::assertSame(1, self::projects()->activityLoads());

        $client->request('GET', self::DETAIL, server: ['HTTP_X_INERTIA_VERSION' => 'old'] + self::VISIT);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('X-Inertia-Location', 'http://localhost/projects/42');
        self::assertResponseHeaderSame('X-Inertia-Version', 'fixture-v1');
        self::assertFalse($client->getResponse()->headers->has('X-Inertia'));
    }

    public function testPartialFormRedirectReceivesItsOwnErrorsAfterAnActivityRefresh(): void
    {
        $client = self::signIn();
        $partial = self::VISIT + ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show'];
        $form = $partial + ['HTTP_X_INERTIA_PARTIAL_DATA' => 'project', 'HTTP_X_INERTIA_ERROR_BAG' => 'rename'];
        $client->jsonRequest(
            'POST',
            self::RENAME,
            ['name' => ''],
            self::writeHeaders($client)
            + $form
            + [
                'HTTP_REFERER' => 'http://localhost/projects/42',
            ],
        );
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->request('GET', self::DETAIL, server: $partial + ['HTTP_X_INERTIA_PARTIAL_DATA' => 'activity']);
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: $form);
        self::assertSame(['rename' => ['name' => 'Enter a project name.']], self::payload($client)['props']['errors']);
    }

    public function testRenameValidationSurvivesPrefetchAndPartialRefreshAndAppearsOnce(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_REFERER' => 'http://localhost/projects/42'];
        $client->jsonRequest('POST', self::RENAME, ['name' => '  '], $headers);
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->request('GET', self::DETAIL, server: self::VISIT + ['HTTP_PURPOSE' => 'prefetch']);
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request(
            'GET',
            self::DETAIL,
            server: self::VISIT
            + [
                'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show',
                'HTTP_X_INERTIA_PARTIAL_DATA' => 'activity',
            ],
        );
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame(['name' => 'Enter a project name.'], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame([], self::payload($client)['props']['errors']);

        $client->jsonRequest('POST', self::RENAME, ['name' => 'Maple'], $headers);
        self::assertResponseRedirects(self::DETAIL, 302);
        $client->request('GET', self::DETAIL, server: self::VISIT + ['HTTP_PURPOSE' => 'prefetch']);
        self::assertArrayNotHasKey('flash', self::payload($client));
        $client->request(
            'GET',
            self::DETAIL,
            server: self::VISIT
            + [
                'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show',
                'HTTP_X_INERTIA_PARTIAL_DATA' => 'activity',
            ],
        );
        self::assertArrayNotHasKey('flash', self::payload($client));
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame('Maple', self::payload($client)['props']['project']['name']);
        self::assertSame(['saved' => true], self::payload($client)['flash']);
        $client->request('GET', '/about', server: self::VISIT);
        self::assertSame('alice', self::payload($client)['props']['viewer']);
        self::assertArrayNotHasKey('flash', self::payload($client));
    }

    public function testInvalidReturnPagePreservesNativeValidationFailure(): void
    {
        $client = self::signIn();
        $client->jsonRequest(
            'POST',
            self::RENAME,
            ['name' => ''],
            self::writeHeaders($client)
            + self::VISIT
            + [
                'HTTP_REFERER' => 'http://localhost/api/legacy',
            ],
        );
        self::assertResponseStatusCodeSame(422);
        self::assertFalse($client->getResponse()->headers->has('Location'));
    }

    public function testCsrfRunsBeforeMappingAndProtectsOrdinaryWrites(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client);
        $client->jsonRequest('POST', self::RENAME, ['name' => ''], self::VISIT);
        self::assertResponseStatusCodeSame(403);
        $client->jsonRequest('POST', self::RENAME, ['name' => 'Changed'], [
            'HTTP_SEC_FETCH_SITE' => 'same-site',
        ] + $headers);
        self::assertResponseStatusCodeSame(403);
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true]);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/projects', server: self::VISIT);
        self::assertSame('Orchard', self::payload($client)['props']['projects'][0]['name']);
        self::assertFalse(self::payload($client)['props']['compact']);
    }

    public function testViewerCannotRenameEvenWithValidCsrf(): void
    {
        $client = self::signIn('viewer');
        $client->jsonRequest('POST', self::RENAME, ['name' => 'Changed'], self::writeHeaders($client) + self::VISIT);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame('Orchard', self::payload($client)['props']['project']['name']);
    }

    public function testQueriesAndMutationsUsePlainJson(): void
    {
        $client = self::signIn();
        $client->request('GET', '/data/projects?q=o');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['errors' => ['q' => ['Enter a longer search term.']]], self::payload($client));

        $client->request('GET', '/data/projects?q=orch');
        self::assertResponseIsSuccessful();
        self::assertFalse($client->getResponse()->headers->has('X-Inertia'));
        self::assertSame(['items' => [['id' => '42', 'name' => 'Orchard']]], self::payload($client));

        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true], self::writeHeaders($client));
        self::assertResponseIsSuccessful();
        self::assertSame(['compact' => true], self::payload($client));
        $client->request('GET', '/projects', server: self::VISIT);
        self::assertTrue(self::payload($client)['props']['compact']);
    }

    private static function signIn(string $username = 'alice'): KernelBrowser
    {
        $client = self::createClient();
        $client->setServerParameter('HTTP_SEC_FETCH_SITE', 'same-origin');
        $client->request('GET', '/login');
        $client->submitForm('Sign in', ['_username' => $username, '_password' => 'demo']);
        self::assertResponseRedirects();
        self::assertSame('/projects', parse_url(
            (string) $client->getResponse()->headers->get('Location'),
            PHP_URL_PATH,
        ));

        return $client;
    }

    /** @return array{HTTP_X_CSRF_TOKEN: string} */
    private static function writeHeaders(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', self::DETAIL);
        $token = $crawler->filter('meta[name="liaison-csrf"]')->attr('content');
        self::assertIsString($token);
        self::assertNotSame('', $token);

        return ['HTTP_X_CSRF_TOKEN' => $token];
    }

    /** @return array<string, mixed> */
    private static function payload(KernelBrowser $client): array
    {
        return json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private static function projects(): Projects
    {
        $projects = self::getContainer()->get('test.projects');
        self::assertInstanceOf(Projects::class, $projects);

        return $projects;
    }
}
