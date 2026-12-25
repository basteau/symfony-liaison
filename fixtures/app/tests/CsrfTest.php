<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Component\BrowserKit\Cookie;

final class CsrfTest extends FixtureTestCase
{
    public function testCsrfRunsBeforeMappingAndProtectsOrdinaryWrites(): void
    {
        $client = self::signIn();
        $headers = self::writeHeaders($client);
        self::postMultipart($client, self::RENAME, ['name' => ''], self::VISIT);
        self::assertResponseStatusCodeSame(403);
        self::postMultipart($client, self::RENAME, ['name' => 'Changed'], [
            'HTTP_SEC_FETCH_SITE' => 'same-site',
        ] + $headers);
        self::assertResponseStatusCodeSame(403);
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true]);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/projects', server: self::VISIT);
        $props = self::payload($client)['props'];
        self::assertSame('Orchard', $props['projects'][0]['name'] ?? null);
        self::assertFalse($props['compact'] ?? null);
    }

    public function testFetchMetadataTakesPrecedenceAndOlderBrowsersCanSendOrigin(): void
    {
        $client = self::signIn();
        $marker = self::writeHeaders($client);
        $client->setServerParameters([]);
        $origin = ['HTTP_ORIGIN' => 'http://localhost'];
        $crossSite = ['HTTP_SEC_FETCH_SITE' => 'cross-site'];
        $sameOrigin = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];

        // Clear history so BrowserKit doesn't add a Referer to each request.
        $client->getHistory()->clear();
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true], $marker);
        self::assertResponseStatusCodeSame(403);

        $client->getHistory()->clear();
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true], $marker + $origin + $crossSite);
        self::assertResponseStatusCodeSame(403);

        $client->getHistory()->clear();
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true], $marker + $origin);
        self::assertResponseIsSuccessful();

        $client->getHistory()->clear();
        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => false], $marker + $sameOrigin);
        self::assertResponseIsSuccessful();
    }

    public function testTwigDoubleSubmitDoesNotChangeLiaisonOrLoseItsProtection(): void
    {
        $client = self::signIn();
        $nonce = bin2hex(random_bytes(16));
        $client->getCookieJar()->set(new Cookie("csrf-token_{$nonce}", 'csrf-token', domain: 'localhost'));
        $client->request('POST', '/legacy', ['_token' => $nonce]);
        self::assertResponseRedirects('/legacy');

        $client->jsonRequest('PATCH', '/data/preferences', ['compact' => true], self::writeHeaders($client));
        self::assertResponseIsSuccessful();

        // Twig still requires the cookie it validated on the first submit.
        $client->request('GET', '/legacy');
        $client->submitForm('Add notice');
        self::assertResponseRedirects('/login');
    }
}
