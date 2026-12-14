<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation;

use Kuleuven\Liaison\Generation\ContractGenerator;
use Kuleuven\Liaison\Generation\GeneratedFiles;
use Kuleuven\Liaison\Generation\RouteDefinitions;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\UX\Router\RouteNormalizer;
use Symfony\UX\Router\RoutesDumper;
use Symfony\UX\Router\TypeScriptRoutePrinter;

final class ModulesTest extends TestCase
{
    private function route(string $method = 'show'): Route
    {
        return new Route(
            '/items/{id}',
            ['_controller' => ModuleController::class . '::' . $method, '_liaison' => true],
            options: ['expose' => true],
            methods: ['GET'],
        );
    }

    private function module(string $method): string
    {
        return str_replace('\\', '/', ModuleController::class) . '/' . $method . '.ts';
    }

    public function testStableImportsAliasesAndInvokable(): void
    {
        $routes = new RouteCollection();
        $routes->add('first_name', $this->route());
        $generator = new ContractGenerator();
        $first = $generator->generate($routes);
        $routes->remove('first_name');
        $routes->add('new_name', $this->route());
        $renamed = $generator->generate($routes);
        self::assertSame(array_keys($first), array_keys($renamed));
        self::assertStringContainsString('"name":"new_name"', $renamed[$this->module('show')]);
        $routes->add('archive', $this->route()->setPath('/archived/{id}'));
        $routes->add('invoke', $this->route('__invoke'));
        $routes->add('hidden', $this->route()->setOption('expose', false));
        $files = $generator->generate($routes);
        self::assertStringContainsString('"archive": endpoint0', $files[$this->module('show')]);
        self::assertStringContainsString('"new_name": endpoint1', $files[$this->module('show')]);
        self::assertStringNotContainsString('hidden', $files[$this->module('show')]);
        self::assertStringContainsString(
            'default as default',
            $files[str_replace('\\', '/', ModuleController::class) . '.ts'],
        );
    }

    public function testUnsupportedVerbsRemainUrlOnly(): void
    {
        $routes = new RouteCollection();
        $routes->add('mixed', $this->route()->setMethods(['GET', 'POST']));
        $source = new ContractGenerator()->generate($routes)[$this->module('show')];
        self::assertStringContainsString('"method":null,"capability":"url"', $source);
        self::assertStringContainsString('URL still available', $source);
    }

    public function testLocalizedSignaturesCannotDisagree(): void
    {
        $routes = new RouteCollection();
        $routes->add('item.en', $this->route()->setDefault('_canonical_route', 'item')->setDefault('_locale', 'en'));
        $routes->add('item.fr', $this
            ->route()
            ->setPath('/articles/{slug}')
            ->setDefault('_canonical_route', 'item')
            ->setDefault('_locale', 'fr'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Incompatible localized signature');
        new ContractGenerator()->generate($routes);
    }

    public function testNormalizerParityWithOfficialDump(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-parity-' . bin2hex(random_bytes(5));
        $routes = new RouteCollection();
        $routes->add('item', $this
            ->route()
            ->setHost('{tenant}.example.test')
            ->setSchemes(['https'])
            ->setDefault('id', 'home')
            ->setRequirement('id', '[a-z]+'));
        $filesystem = new Filesystem();
        try {
            new RoutesDumper(new RouteNormalizer(), new TypeScriptRoutePrinter(), $filesystem)->dump(
                $routes,
                $directory,
                false,
            );
            $normalized = json_encode(
                new RouteDefinitions()->normalize($routes->get('item')),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
            // Compare the adapter output literally against the official dumper, without parsing emitted JS.
            self::assertStringContainsString(
                '"item": ' . $normalized,
                (string) file_get_contents($directory . '/index.js'),
            );
        } finally {
            $filesystem->remove($directory);
        }
    }

    public function testOwnershipNoopPruningAndSymlinkRefusal(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-owned-' . bin2hex(random_bytes(5));
        $filesystem = new Filesystem();
        $writer = new GeneratedFiles();
        try {
            $writer->write($directory, ['App/first.ts' => 'first', 'App/stale.ts' => 'stale']);
            file_put_contents($directory . '/host.ts', 'owned by host');
            touch($directory . '/App/first.ts', 1234567890);
            $writer->write($directory, ['App/first.ts' => 'first']);
            clearstatcache();
            self::assertSame(1234567890, filemtime($directory . '/App/first.ts'));
            self::assertFileDoesNotExist($directory . '/App/stale.ts');
            self::assertFileExists($directory . '/host.ts');
            $manifest = file_get_contents($directory . '/.liaison-manifest.json');
            symlink($directory . '/host.ts', $directory . '/App/link.ts');
            try {
                $writer->write($directory, ['App/link.ts' => 'overwrite']);
                self::fail('Symlinks must be refused.');
            } catch (LogicException) {
                self::assertSame('owned by host', file_get_contents($directory . '/host.ts'));
                self::assertSame($manifest, file_get_contents($directory . '/.liaison-manifest.json'));
                self::assertFileExists($directory . '/App/first.ts');
            }
        } finally {
            $filesystem->remove($directory);
        }
    }
}

class ModuleController
{
    public function show(string $id): Response
    {
        throw new LogicException('Never invoke controllers.');
    }

    public function __invoke(): Response
    {
        throw new LogicException('Never invoke controllers.');
    }
}
