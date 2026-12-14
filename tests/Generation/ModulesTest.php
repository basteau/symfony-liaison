<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation;

use Kuleuven\Liaison\Generation\ContractGenerator;
use Kuleuven\Liaison\Generation\GeneratedFiles;
use Kuleuven\Liaison\Generation\RouteDefinitions;
use Kuleuven\Liaison\ProjectLayout;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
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

    public function testRegisteredSubclassAndIndependentSliceTypes(): void
    {
        $routes = new RouteCollection();
        $routes->add('compare', $this
            ->route()
            ->setDefault('_controller', [SliceController::class, 'compare'])
            ->setDefault('_format', 'json'));
        $layout = new ProjectLayout(
            'ui',
            'assets/contracts',
            ['tests/Generation/Frontend'],
            ['Store' => 'features/Store/Views'],
            ['*' => __NAMESPACE__],
        );
        $generator = new ContractGenerator($layout, dirname(__DIR__, 2));
        $files = $generator->generate($routes, defaultLocale: 'nl');
        $base = str_replace('\\', '/', __NAMESPACE__);
        self::assertSame([], $generator->diagnostics);
        self::assertStringContainsString(
            'tests/Generation/ModulesTest.php:',
            $files["$base/SliceController/compare.ts"],
        );
        self::assertArrayHasKey("$base/Frontend/Blog/Feed.ts", $files);
        self::assertStringContainsString("'../../features/Store/Views'", $files['context.ts']);
        self::assertStringContainsString('const defaultLocale = "nl"', $files['context.ts']);
        self::assertStringContainsString("import type { View } from './Billing/View'", $files["$base/Comparison.ts"]);
        self::assertStringContainsString(
            "import type { View as View_2 } from './Catalog/View'",
            $files["$base/Comparison.ts"],
        );
        self::assertStringContainsString(
            'billing: View; catalog: View_2; previous: Comparison | null',
            $files["$base/Comparison.ts"],
        );
        self::assertStringNotContainsString('import type', $files["$base/Catalog/View.ts"]);
    }

    public function testAmbiguousMappingsAndOpaqueWritesRetainTheirOwnDiagnostics(): void
    {
        $routes = new RouteCollection();
        $routes->add('get_body', $this->route('mixed'));
        $routes->add('write_both', $this->route('mixed')->setMethods(['POST']));
        $routes->add('opaque', $this->route()->setMethods(['POST']));
        $routes->add('two_verbs', $this->route()->setMethods(['POST', 'HEAD']));
        $files = new ContractGenerator()->generate($routes);
        self::assertSame(2, substr_count($files[$this->module('mixed')], ' */'));
        self::assertSame(2, substr_count($files[$this->module('mixed')], '"capability":"url"'));
        self::assertStringContainsString('RedirectResponse for useForm', $files[$this->module('show')]);
        self::assertStringContainsString('"method":null', $files[$this->module('show')]);
    }

    public function testRejectsInvalidExportsWithLocation(): void
    {
        $routes = new RouteCollection();
        $routes->add('invalid', $this->route('while'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ModuleController::while (tests/Generation/ModulesTest.php:');
        new ContractGenerator()->generate($routes);
    }

    public function testFailedWriteKeepsPreviousManifestAndNeverPrunesDirectories(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-failure-' . bin2hex(random_bytes(5));
        $filesystem = new Filesystem();
        try {
            $writer = new GeneratedFiles();
            $writer->write($directory, ['old.ts' => 'old']);
            $manifest = $filesystem->readFile("$directory/.liaison-manifest.json");
            $broken = $this->createStub(Filesystem::class);
            $broken->method('dumpFile')->willThrowException(new \RuntimeException('disk full'));
            try {
                new GeneratedFiles($broken)->write($directory, ['new.ts' => 'new']);
                self::fail('Expected write failure.');
            } catch (\RuntimeException $error) {
                self::assertSame('disk full', $error->getMessage());
                self::assertFileExists("$directory/old.ts");
                self::assertSame($manifest, $filesystem->readFile("$directory/.liaison-manifest.json"));
            }
            $filesystem->remove("$directory/old.ts");
            $filesystem->dumpFile("$directory/old.ts/host", 'host');
            try {
                $writer->write($directory, []);
                self::fail('Expected directory refusal.');
            } catch (LogicException) {
                self::assertFileExists("$directory/old.ts/host");
            }
        } finally {
            $filesystem->remove($directory);
        }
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
                new RouteDefinitions()->normalize($routes->get('item') ?? throw new LogicException()),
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
    public function compare(): Comparison
    {
        throw new LogicException();
    }

    public function mixed(#[MapQueryString] Comparison $query, #[MapRequestPayload] Comparison $body): Comparison
    {
        throw new LogicException();
    }

    public function while(): Response
    {
        throw new LogicException();
    }

    public function show(string $id): Response
    {
        throw new LogicException('Never invoke controllers.');
    }

    public function __invoke(): Response
    {
        throw new LogicException('Never invoke controllers.');
    }
}

final class SliceController extends ModuleController {}

final readonly class Comparison
{
    public function __construct(
        public Billing\View $billing,
        public Catalog\View $catalog,
        public ?self $previous,
    ) {}
}
