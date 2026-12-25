<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Runtime\AssetVersion;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AssetVersionTest extends TestCase
{
    public function testSelectsOnlyTheLiaisonEntryAndPreservesAbsoluteUrls(): void
    {
        $manifest = tempnam(sys_get_temp_dir(), 'liaison-');
        self::assertIsString($manifest);
        try {
            file_put_contents($manifest, json_encode([
                'devServer' => ['client' => 'http://localhost:5173/@vite/client'],
                'entryPoints' => [
                    'app' => ['js' => ['host.js']],
                    'liaison' => [
                        'js' => ['http://localhost:5173/app.ts'],
                        'css' => ['liaison/style.css'],
                        'preload' => ['/shared.js'],
                        'dynamic' => ['about.js'],
                    ],
                ],
            ], JSON_THROW_ON_ERROR));
            $assets = new AssetVersion(entrypoints: $manifest);
            self::assertSame(hash_file('sha256', $manifest), $assets->current());
            self::assertSame(
                [
                    'js' => ['http://localhost:5173/@vite/client', 'http://localhost:5173/app.ts'],
                    'css' => ['/portal/liaison/style.css'],
                    'preload' => ['/shared.js'],
                    'refresh' => [],
                ],
                $assets->files('/portal'),
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessageMatches('/Vite development server/');
            (new AssetVersion($manifest, production: true))->files('/portal');
        } finally {
            unlink($manifest);
        }
    }

    public function testDevelopmentServerNamesTheReactRefreshRuntime(): void
    {
        $manifest = tempnam(sys_get_temp_dir(), 'liaison-');
        self::assertIsString($manifest);
        try {
            file_put_contents($manifest, json_encode([
                'devServer' => ['client' => null, 'reactRefresh' => 'http://localhost:5173/@react-refresh'],
                'entryPoints' => ['liaison' => ['js' => ['http://localhost:5173/app.tsx']]],
            ], JSON_THROW_ON_ERROR));
            self::assertSame(
                [
                    'js' => ['http://localhost:5173/app.tsx'],
                    'css' => [],
                    'preload' => [],
                    'refresh' => ['http://localhost:5173/@react-refresh'],
                ],
                (new AssetVersion($manifest))->files(''),
            );
        } finally {
            unlink($manifest);
        }
    }

    public function testCustomShellCanOptOutWhileMissingBuildFailsClearly(): void
    {
        self::assertSame([], (new AssetVersion())->files(''));
        $this->expectException(RuntimeException::class);
        (new AssetVersion(entrypoints: __DIR__ . '/missing.json'))->files('');
    }
}
