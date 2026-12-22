<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Test;

use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/** Check which Vue page a controller rendered, in a PHPUnit test case. */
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
}
