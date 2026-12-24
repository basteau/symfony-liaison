<?php

declare(strict_types=1);

namespace App\Tests;

final class ValidationTest extends FixtureTestCase
{
    public function testSymfonyResolvesAndValidatesQueryParameters(): void
    {
        $client = self::signIn();
        $client->request('GET', '/edge/query?sort-by=desc');
        self::assertSame(['desc', null, 1, true], self::payload($client));
        $client->request('GET', '/edge/query?sort-by=asc&score=1.5&page=2&active=0');
        self::assertSame(['asc', 1.5, 2, false], self::payload($client));
        foreach (['', 'sort-by=invalid', 'sort-by=asc&page=invalid'] as $query) {
            $client->request('GET', '/edge/query?' . $query);
            self::assertResponseStatusCodeSame(404);
        }

        $client->request('GET', '/edge/filter?filter[name]=');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['filter.name' => ['Enter a project name.']], self::payload($client)['errors']);
    }

    public function testJsonListsKeepEmptyArraysAndIndexedWireErrors(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client);
        $item = ['team_members' => [['email' => 'a@example.org']]];
        foreach ([[], [$item]] as $items) {
            $client->jsonRequest('POST', '/edge/batch', $items, $headers);
            self::assertResponseIsSuccessful();
            self::assertSame((string) count($items), $client->getResponse()->getContent());
        }
        foreach (['', [], null] as $invalid) {
            $client->jsonRequest('POST', '/edge/batch', [$item, ['team_members' => [['email' => $invalid]]]], $headers);
            self::assertResponseStatusCodeSame(422);
            $errors = self::payload($client)['errors'];
            self::assertIsArray($errors);
            self::assertSame(['1.team_members.0.email'], array_keys($errors));
        }
    }

    public function testOmittedBodyUsesTheArgumentDefaultOrNull(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client);
        $client->request('POST', '/edge/default', server: $headers);
        self::assertSame(['name' => 'default'], self::payload($client));
        $client->request('POST', '/edge/nullable', server: $headers);
        self::assertResponseStatusCodeSame(204);
        $client->jsonRequest('POST', '/edge/nullable', ['name' => 'chosen'], $headers);
        self::assertSame(['name' => 'chosen'], self::payload($client));
    }

    public function testNestedRenamedValidationErrorsAreBaggedOnceAndSurviveOtherFormsAndPages(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_X_LIAISON_PAGE' => self::DETAIL];
        $client->jsonRequest(
            'POST',
            '/edge/validation',
            ['team_members' => [['email' => '']]],
            $headers
            + [
                'HTTP_X_INERTIA_ERROR_BAG' => 'invite',
            ],
        );
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->jsonRequest(
            'POST',
            self::RENAME,
            ['name' => ''],
            $headers
            + [
                'HTTP_X_INERTIA_ERROR_BAG' => 'rename',
            ],
        );
        self::assertResponseRedirects(self::DETAIL, 303);
        $client->request('GET', '/about', server: self::VISIT + ['HTTP_X_INERTIA_ERROR_BAG' => 'invite']);
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: self::VISIT);
        self::assertSame([], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: self::VISIT + ['HTTP_X_INERTIA_ERROR_BAG' => 'invite']);
        self::assertSame(
            ['invite' => ['team_members.0.email' => 'Enter an email address.']],
            self::payload($client)['props']['errors'],
        );
        $client->request('GET', self::DETAIL, server: self::VISIT + ['HTTP_X_INERTIA_ERROR_BAG' => 'rename']);
        self::assertSame(['rename' => ['name' => 'Enter a project name.']], self::payload($client)['props']['errors']);
        $client->request('GET', self::DETAIL, server: self::VISIT + ['HTTP_X_INERTIA_ERROR_BAG' => 'invite']);
        self::assertSame([], self::payload($client)['props']['errors']);
    }

    public function testNestedTypeErrorsKeepWirePathsAndJsonRemainsUnbagged(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client) + self::VISIT + ['HTTP_X_INERTIA_ERROR_BAG' => 'invite'];
        foreach ([['email' => []], ['email' => null], []] as $member) {
            $client->jsonRequest('POST', '/edge/validation.json', ['team_members' => [$member]], $headers);
            self::assertResponseStatusCodeSame(422);
            $payload = self::payload($client);
            self::assertIsArray($payload['errors']);
            self::assertSame(['team_members.0.email'], array_keys($payload['errors']));
            self::assertIsArray($payload['errors']['team_members.0.email']);
        }
    }
}
