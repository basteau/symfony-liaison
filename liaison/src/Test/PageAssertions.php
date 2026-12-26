<?php

declare(strict_types=1);

namespace Basteau\Liaison\Test;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Submit forms and check which page a controller rendered, in a PHPUnit test case. */
trait PageAssertions
{
    /** @param array<string, mixed> $props Expected values by prop name or path, such as 'project.name'. */
    public static function assertPage(Response $response, string $component, array $props = []): void
    {
        $page = self::page($response);
        Assert::assertSame($component, $page['component'], 'The response renders another page.');
        foreach ($props as $path => $expected) {
            $value = $page['props'];
            foreach (explode('.', $path) as $key) {
                Assert::assertIsArray($value, "Prop '$path' does not exist.");
                Assert::assertArrayHasKey($key, $value, "Prop '$path' does not exist.");
                /** @var mixed $value */
                $value = $value[$key];
            }
            Assert::assertSame($expected, $value, "Prop '$path' has another value.");
        }
    }

    /**
     * Read the page from the HTML document or from the JSON response of an Inertia visit.
     *
     * @return array{component: string, props: array<string, mixed>, url: string, version: string, ...<string, mixed>}
     */
    public static function page(Response $response): array
    {
        $content = (string) $response->getContent();
        if (!$response->headers->has('X-Inertia')) {
            preg_match('~<script[^>]*\sdata-page="app"[^>]*>(.*?)</script>~s', $content, $match);
            $content = $match[1] ?? '';
        }
        $page = json_decode($content, associative: true);
        Assert::assertIsArray(
            $page,
            "Expected a Liaison page, got a response with status {$response->getStatusCode()}.",
        );
        Assert::assertArrayHasKey('component', $page);

        /** @var array{component: string, props: array<string, mixed>, url: string, version: string, ...<string, mixed>} $page */
        return $page;
    }

    /**
     * Submit a form from the page that the client shows, and follow the redirect like the browser.
     *
     * @param array<array-key, mixed> $data Form values, and an UploadedFile for each selected file.
     * @return Response The next page, or the same page with its validation errors.
     */
    public static function submit(KernelBrowser $client, string $method, string $url, array $data = []): Response
    {
        $from = $client->getRequest()->getRequestUri();
        // Only the HTML document has the CSRF token, not the JSON response of a previous submit.
        $crawler = $client->request('GET', $from);
        $page = self::page($client->getResponse());
        $headers = [
            'HTTP_ACCEPT' => 'text/html, application/xhtml+xml',
            'HTTP_ORIGIN' => $client->getRequest()->getSchemeAndHttpHost(),
            'HTTP_X_CSRF_TOKEN' => $crawler->filter('meta[name="liaison-csrf"]')->attr('content'),
            'HTTP_X_INERTIA' => 'true',
            'HTTP_X_INERTIA_VERSION' => $page['version'],
            'HTTP_X_LIAISON_PAGE' => $from,
        ];
        [$fields, $files] = self::multipart($data);
        if ($files) {
            $client->request($method, $url, $fields, $files, ['CONTENT_TYPE' => 'multipart/form-data'] + $headers);
        } else {
            $client->jsonRequest($method, $url, $data, $headers);
        }
        while ($client->getResponse()->isRedirect()) {
            $client->followRedirect();
        }

        return $client->getResponse();
    }

    /**
     * Inertia sends JSON, or text fields next to the files when there is one.
     *
     * @param array<array-key, mixed> $data
     * @return array{array<array-key, mixed>, array<array-key, mixed>}
     */
    private static function multipart(array $data): array
    {
        $fields = $files = [];
        foreach ($data as $name => $value) {
            if ($value instanceof UploadedFile) {
                $files[$name] = $value;
                continue;
            }
            [$fields[$name], $nested] = is_array($value)
                ? self::multipart($value)
                : [is_bool($value) ? (string) (int) $value : $value, []];
            if ($nested) {
                $files[$name] = $nested;
            }
        }

        return [$fields, $files];
    }
}
