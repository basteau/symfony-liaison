<?php

declare(strict_types=1);

namespace App\Tests;

final class ValidationTest extends FixtureTestCase
{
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
