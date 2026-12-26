<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class LiveValidationTest extends FixtureTestCase
{
    private const array VALID = ['name' => 'Birch', 'seats' => '3', 'start_date' => '2026-06-01'];

    public function testAnswersForTheRequestedFieldsWithoutRunningTheAction(): void
    {
        $client = self::signIn();
        self::assertSame(
            ['name' => ['Enter a project name.']],
            self::ask($client, self::RENAME, ['name' => ''], 'name'),
        );
        self::assertSame([], self::ask($client, self::RENAME, ['name' => 'Birch'], 'name'));
        self::assertSame([], self::ask($client, self::RENAME, ['name' => ''], 'cover'));
        self::assertSame(['name' => ['Enter a project name.']], self::ask($client, self::RENAME, ['name' => '']));
        self::assertSame('Orchard', self::projects()->visibleProject('42')->name);
        self::assertSame([], self::ask($client, '/edge/live', self::VALID, 'name,seats,start_date'));
    }

    /** An empty number can't be mapped, and then Symfony skips the constraints of every other field. */
    public function testChecksAFieldNextToOneThatCannotBeMapped(): void
    {
        $client = self::signIn();
        $draft = [
            'name' => ' ',
            'seats' => '',
            'start_date' => '2025-06-01',
            'members' => [['email' => 'a@example.org', 'age' => '3'], ['email' => 'nobody', 'age' => '']],
            'terms' => 'off',
            'rating' => '6',
        ];
        foreach ([
            'name' => 'Enter a name.',
            'start_date' => 'Choose a later date.',
            'members.1.email' => 'Enter an email address.',
            'terms' => 'Accept the terms.',
            'rating' => 'At most five.',
        ] as $field => $message) {
            self::assertSame([$field => [$message]], self::ask($client, '/edge/live', $draft, $field));
        }
        self::assertSame(
            ['rating' => ['Choose a rating.']],
            self::ask($client, '/edge/live', ['rating' => null] + $draft, 'rating'),
        );
        self::assertSame(['seats'], array_keys(self::ask($client, '/edge/live', $draft, 'seats')));

        $valid = ['name' => 'Birch', 'start_date' => '', 'terms' => 'on', 'rating' => '5'] + $draft;
        self::assertSame([], self::ask($client, '/edge/live', $valid, 'name,start_date,terms,rating,members.0'));
        // A JSON endpoint keeps strict types.
        self::assertSame(['rating'], array_keys(self::ask($client, '/edge/live.json', $valid, 'name,rating')));
    }

    public function testReportsAFieldAndAnUploadTogether(): void
    {
        $client = self::signIn();
        $photo = new UploadedFile(__FILE__, 'photo.txt', test: true);
        $client->request(
            'POST',
            '/edge/live',
            ['name' => ' ', 'seats' => ''],
            ['photo' => $photo],
            self::headers('name,photo') + ['CONTENT_TYPE' => 'multipart/form-data; boundary=test'],
        );
        self::assertSame(
            ['name' => ['Enter a name.'], 'photo' => ['Choose an image.']],
            self::payload($client)['errors'],
        );
        self::assertSame(['photo'], array_keys(self::ask($client, '/edge/live', self::VALID, 'photo')));
    }

    /** @param non-empty-string $environment */
    #[TestWith(['test'])]
    #[TestWith(['session_csrf'])]
    public function testAnswersOnlyItsOwnOriginAndLeavesWritesProtected(string $environment): void
    {
        $client = self::signIn(environment: $environment);
        $client->setServerParameters([]);
        foreach ([
            [['HTTP_SEC_FETCH_SITE' => 'same-origin'], 204],
            [['HTTP_ORIGIN' => 'http://localhost'], 204],
            [['HTTP_SEC_FETCH_SITE' => 'cross-site'], 403],
            [['HTTP_SEC_FETCH_SITE' => 'same-site'], 403],
            [['HTTP_ORIGIN' => 'http://evil.test'], 403],
            [[], 403],
        ] as [$origin, $status]) {
            // BrowserKit adds a Referer from its history.
            $client->getHistory()->clear();
            self::ask($client, self::RENAME, ['name' => 'Birch'], 'name', $origin);
            self::assertResponseStatusCodeSame($status, json_encode($origin, JSON_THROW_ON_ERROR));
        }

        // An action without input has nothing to validate, so the header must not replace its token.
        $client->jsonRequest('POST', '/sign-out', server: [
            'HTTP_PRECOGNITION' => 'true',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ]);
        self::assertResponseStatusCodeSame(403);
        $client->getHistory()->clear();
        $client->jsonRequest('POST', self::RENAME, ['name' => 'Birch'], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAppliesTheAccessAttributesOfTheAction(): void
    {
        $client = self::signIn('viewer');
        self::ask($client, '/edge/live', ['name' => ''], 'name');
        self::assertResponseStatusCodeSame(403);
        self::assertResponseHeaderSame('Precognition', 'true');
    }

    #[TestWith([100])]
    #[TestWith([-1])]
    #[TestWith([-20_000])]
    public function testDoesNotRunTheActionWhenAnotherListenerStopsTheEvent(int $priority): void
    {
        $client = self::signIn();
        $client->disableReboot();
        self::getContainer()
            ->get('event_dispatcher')
            ->addListener(
                KernelEvents::CONTROLLER_ARGUMENTS,
                static fn(ControllerArgumentsEvent $event) => $event->stopPropagation(),
                $priority,
            );
        $client->catchExceptions(true);
        self::ask($client, self::RENAME, ['name' => 'Hacked'], 'name');
        self::assertSame('Orchard', self::projects()->visibleProject('42')->name);
    }

    private static function headers(?string $only): array
    {
        return ['HTTP_PRECOGNITION' => 'true'] + ($only === null ? [] : ['HTTP_PRECOGNITION_VALIDATE_ONLY' => $only]);
    }

    /** @return array<string, list<string>> The errors. */
    private static function ask(
        KernelBrowser $client,
        string $url,
        array $draft,
        ?string $only = null,
        array $headers = [],
    ): array {
        $client->jsonRequest('POST', $url, $draft, $headers + self::headers($only));
        $response = $client->getResponse();
        self::assertSame('true', $response->headers->get('Precognition'), (string) $response->getContent());
        self::assertSame(
            $response->getStatusCode() === 204 ? 'true' : null,
            $response->headers->get('Precognition-Success'),
        );

        if ($response->getStatusCode() !== 422) {
            return [];
        }
        /** @var array<string, list<string>> $errors */
        $errors = self::payload($client)['errors'];

        return $errors;
    }
}
