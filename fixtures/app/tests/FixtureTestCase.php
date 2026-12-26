<?php

declare(strict_types=1);

namespace App\Tests;

use App\Projects;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * @phpstan-type FixturePayload array{
 *   props?: array{activity?: array{items:list<string>}, project?: array{name:string},
 *     projects?: list<array{name:string}>, errors: array, viewer?: string, compact?: bool},
 *   message?: string, flash?: array, ...
 * }
 */
abstract class FixtureTestCase extends WebTestCase
{
    protected const string DEMO_LOGIN = 'demo';
    protected const array VISIT = [
        'HTTP_X_INERTIA' => 'true',
        'HTTP_X_INERTIA_VERSION' => ':en',
    ];
    protected const string DETAIL = '/projects/42';
    protected const string RENAME = '/projects/42/rename';

    protected function setUp(): void
    {
        parent::setUp();
        $database = dirname(__DIR__) . '/var/test-projects.sqlite';
        if (is_file($database)) {
            unlink($database);
        }
    }

    protected static function signIn(
        string $username = 'alice',
        bool $debug = true,
        string $environment = 'test',
    ): KernelBrowser {
        $client = self::createClient(['debug' => $debug, 'environment' => $environment]);
        $client->setServerParameter('HTTP_SEC_FETCH_SITE', 'same-origin');
        $client->request('GET', '/login');
        $client->submitForm('Sign in', ['_username' => $username, '_password' => self::DEMO_LOGIN]);
        self::assertResponseRedirects();
        self::assertSame('/projects', parse_url(
            (string) $client->getResponse()->headers->get('Location'),
            PHP_URL_PATH,
        ));

        return $client;
    }

    /** @return array{HTTP_X_CSRF_TOKEN: string} */
    protected static function writeHeaders(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', self::DETAIL);
        $token = $crawler->filter('meta[name="liaison-csrf"]')->attr('content');
        self::assertIsString($token);
        self::assertNotSame('', $token);

        return ['HTTP_X_CSRF_TOKEN' => $token];
    }

    protected static function postMultipart(
        KernelBrowser $client,
        string $url,
        array $payload,
        array $headers,
        array $files = [],
    ): void {
        $client->request(
            'POST',
            $url,
            $payload,
            $files,
            $headers + ['CONTENT_TYPE' => 'multipart/form-data; boundary=test'],
        );
    }

    /** @return FixturePayload */
    protected static function payload(KernelBrowser $client): array
    {
        /** @var FixturePayload $data */
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    protected static function projects(): Projects
    {
        $projects = self::getContainer()->get('test.projects');
        self::assertInstanceOf(Projects::class, $projects);

        return $projects;
    }
}
