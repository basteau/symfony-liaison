<?php

declare(strict_types=1);

namespace App\Tests;

use Basteau\Liaison\Test\PageAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MixedApplicationTest extends FixtureTestCase
{
    use PageAssertions;

    public function testFirewallChoosesTheCorrectLoginResponse(): void
    {
        $client = self::createClient();
        $client->request('GET', '/projects');
        self::assertResponseRedirects('/login');
        $client->request('GET', '/projects', server: self::VISIT);
        self::assertResponseRedirects('/login');
        $client->request('GET', '/login', server: self::VISIT);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('X-Inertia-Location', 'http://localhost/login');

        $client->request('GET', '/data/projects');
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('X-Session-Required', 'true');
        self::assertSame('Sign in required.', self::payload($client)['message']);
    }

    public function testLogoutRequiresCsrfAndRevokesPageAndJsonAccess(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client);
        $client->request('POST', '/sign-out');
        self::assertResponseStatusCodeSame(403);
        self::assertResponseNotHasHeader('X-Project-Denial');
        $client->request('POST', '/sign-out', server: $headers);
        self::assertResponseStatusCodeSame(204);

        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertResponseRedirects('/login');
        self::postMultipart($client, self::RENAME, ['name' => 'Changed'], $headers + self::VISIT);
        self::assertResponseRedirects('/login');
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true], $headers);
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('X-Session-Required', 'true');
        self::assertSame('Orchard', self::projects()->visibleProject('42')->name);
        self::assertFalse(self::projects()->isCompact('alice'));
    }

    public function testLegacyFlashAndApiAreIndependentOfLiaison(): void
    {
        $client = self::signIn();
        $client->request('GET', '/legacy');
        $client->submitForm('Add notice');
        self::assertResponseRedirects('/legacy');
        // The visit becomes a document navigation without consuming Twig's flash message.
        $client->request('GET', '/legacy?from=vue', server: self::VISIT);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('X-Inertia-Location', 'http://localhost/legacy?from=vue');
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
        /** @var array{component:string, encryptHistory:bool, props:array<string, mixed>, sharedProps:list<string>, deferredProps:array} $page */
        $page = json_decode($crawler->filter('script[data-page]')->text(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('Projects/Show', $page['component']);
        self::assertTrue($page['encryptHistory']);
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
        self::assertTrue(self::payload($client)['encryptHistory'] ?? null);
        self::assertSame(['Created project 42'], self::payload($client)['props']['activity']['items']);
        self::assertArrayNotHasKey('project', self::payload($client)['props']);
        self::assertArrayNotHasKey('viewer', self::payload($client)['props']);
        self::assertSame(1, self::projects()->activityLoads());

        $client->request('GET', self::DETAIL, server: ['HTTP_X_INERTIA_VERSION' => 'old'] + self::VISIT);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('X-Inertia-Location', 'http://localhost/projects/42');
        self::assertResponseHeaderSame('X-Inertia-Version', ':en');
        self::assertFalse($client->getResponse()->headers->has('X-Inertia'));
    }

    public function testChangingLocaleReloadsTheDocumentBeforeReturningTranslatedProps(): void
    {
        $client = self::signIn();
        $french = ['HTTP_ACCEPT_LANGUAGE' => 'fr'];
        $client->request('GET', '/projects', server: $french + self::VISIT);
        self::assertResponseStatusCodeSame(409);
        self::assertResponseHeaderSame('X-Inertia-Location', 'http://localhost/projects');
        self::assertResponseHeaderSame('X-Inertia-Version', ':fr');
        $client->request('GET', '/projects', server: $french);
        self::assertSelectorExists('html[lang="fr"]');
    }

    #[TestWith(['test'])]
    #[TestWith(['session_csrf'])]
    public function testSubmitBehavesLikeTheBrowserForm(string $environment): void
    {
        $client = self::signIn(environment: $environment);
        $client->setServerParameters([]);
        $client->request('GET', self::DETAIL);
        $response = self::submit($client, 'POST', self::RENAME, ['name' => '']);
        self::assertPage($response, 'Projects/Show', ['errors' => ['name' => 'Enter a project name.']]);

        // Correct the error on the page that shows it, now with a file.
        $image = dirname(__DIR__) . '/var/cover.png';
        file_put_contents($image, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true,
        ));
        $cover = new UploadedFile($image, 'cover.png', test: true);
        $response = self::submit($client, 'POST', self::RENAME, ['name' => 'Maple', 'cover' => $cover]);
        self::assertPage($response, 'Projects/Show', ['errors' => [], 'project.name' => 'Maple']);
        self::assertSame(['saved' => true], self::page($response)['flash'] ?? null);
        self::assertNotNull(self::page($response)['props']['cover']);
    }

    public function testSubmitReturnsARefusalThatIsNotARedirect(): void
    {
        $client = self::signIn('viewer');
        $client->request('GET', self::DETAIL);
        self::assertSame(403, self::submit($client, 'POST', self::RENAME, ['name' => 'Maple'])->getStatusCode());
    }

    public function testRenameAcceptsJsonWithoutACover(): void
    {
        $client = self::signIn();
        $client->jsonRequest('POST', self::RENAME, ['name' => 'Maple'], self::writeHeaders($client) + self::VISIT);
        self::assertResponseRedirects(self::DETAIL);
        self::assertSame('Maple', self::projects()->visibleProject('42')->name);
    }

    public function testPartialFormRedirectReceivesItsOwnErrorsAfterAnActivityRefresh(): void
    {
        $client = self::signIn();
        $partial = self::VISIT + ['HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Projects/Show'];
        $form = $partial + ['HTTP_X_INERTIA_PARTIAL_DATA' => 'project', 'HTTP_X_INERTIA_ERROR_BAG' => 'rename'];
        self::postMultipart(
            $client,
            self::RENAME,
            ['name' => ''],
            self::writeHeaders($client)
            + $form
            + [
                'HTTP_REFERER' => 'http://localhost/projects/42',
            ],
        );
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->request('GET', self::DETAIL, server: self::VISIT + ['HTTP_X_INERTIA_ERROR_BAG' => 'other']);
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: $partial + ['HTTP_X_INERTIA_PARTIAL_DATA' => 'activity']);
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: $form);
        self::assertSame(['rename' => ['name' => 'Enter a project name.']], self::payload($client)['props']['errors']);
    }

    public function testDocumentLoadLeavesValidationErrorsForTheMatchingInertiaVisit(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_X_LIAISON_PAGE' => self::DETAIL];
        self::postMultipart($client, self::RENAME, ['name' => ''], $headers);
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->request('GET', self::DETAIL);
        self::assertPage($client->getResponse(), 'Projects/Show', ['errors' => []]);
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame(['name' => 'Enter a project name.'], self::payload($client)['props']['errors']);
    }

    public function testRenameValidationSurvivesPrefetchAndPartialRefreshAndAppearsOnce(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_REFERER' => 'http://localhost/projects/42'];
        self::postMultipart($client, self::RENAME, ['name' => '  '], $headers);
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

        self::postMultipart($client, self::RENAME, ['name' => 'Maple'], $headers);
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
        self::postMultipart(
            $client,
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

    public function testValidationReturnsToThePageUnderAStrictReferrerPolicy(): void
    {
        $client = self::signIn();
        self::postMultipart(
            $client,
            self::RENAME,
            ['name' => ''],
            self::writeHeaders($client)
            + self::VISIT
            + [
                'HTTP_REFERER' => 'http://localhost/',
                'HTTP_X_LIAISON_PAGE' => self::DETAIL,
            ],
        );
        self::assertResponseRedirects(self::DETAIL, 303);
    }

    public function testRedirectsDoNotDependOnTheDeclaredReturnType(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_X_LIAISON_PAGE' => self::DETAIL];
        $client->jsonRequest('POST', '/edge/opaque', ['name' => ''], $headers);
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->jsonRequest('DELETE', '/edge/opaque', ['name' => 'Maple'], $headers);
        self::assertResponseRedirects('/legacy', 303);
    }

    public function testListInputsReachTheControllerAsObjects(): void
    {
        $client = self::signIn();
        $client->jsonRequest(
            'POST',
            '/edge/team',
            ['members' => [['name' => 'ada']], 'roles' => ['lead' => ['name' => 'lin']]],
            self::writeHeaders($client),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(
            ['members' => [['name' => 'ADA']], 'roles' => ['lead' => ['name' => 'LIN']], 'due' => null],
            self::payload($client),
        );
    }

    public function testUploadsKeepTheirFieldAndReportInvalidFiles(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_X_LIAISON_PAGE' => self::DETAIL];
        $photo = static fn(string $content): UploadedFile => new UploadedFile(
            (static function () use ($content): string {
                $path = (string) tempnam(sys_get_temp_dir(), 'liaison-');
                file_put_contents($path, $content);

                return $path;
            })(),
            'photo.gif',
            test: true,
        );
        $gif = (string) base64_decode('R0lGODlhAQABAAAAACwAAAAAAQABAAACAkQBADs=', strict: true);
        self::postMultipart($client, '/edge/photo', ['name' => 'Oak'], $headers, ['photo' => $photo($gif)]);
        self::assertResponseRedirects('/projects?name=Oak&size=' . strlen($gif));
        self::postMultipart($client, '/edge/photo', ['name' => 'Oak'], $headers, ['photo' => $photo('text')]);
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame(['photo' => 'Choose an image.'], self::payload($client)['props']['errors']);
    }

    public function testVoidMutationsAnswerWithoutContent(): void
    {
        $client = self::signIn();
        $client->jsonRequest('POST', '/edge/ping', server: self::writeHeaders($client));
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $client->getResponse()->getContent());
    }

    public function testViewerCannotRenameEvenWithValidCsrf(): void
    {
        $client = self::signIn('viewer');
        self::postMultipart($client, self::RENAME, ['name' => 'Changed'], self::VISIT);
        self::assertResponseStatusCodeSame(403);
        self::assertResponseNotHasHeader('X-Project-Denial');
        self::postMultipart($client, self::RENAME, ['name' => 'Changed'], self::writeHeaders($client) + self::VISIT);
        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('X-Project-Denial', 'permission');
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
}
