<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\ContractGenerator;
use Basteau\Liaison\Generation\Discovery;
use Basteau\Liaison\Generation\EndpointDefinition;
use Basteau\Liaison\Generation\Transport;
use Basteau\Liaison\ProjectLayout;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class ModulesTest extends TestCase
{
    private function route(string $method = 'show'): Route
    {
        return new Route(
            '/items/{id}',
            ['_controller' => ModuleController::class . '::' . $method, '_liaison' => true],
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
        $routes->add('item_new', $this->route('new')->setPath('/items/new'));
        $routes->add('item_delete', $this->route('delete')->setMethods(['DELETE']));
        $routes->add('invoke', $this->route('__invoke'));
        $routes->add('hidden', $this->route()->setOption('expose', false));
        $files = $generator->generate($routes);
        self::assertStringContainsString('"archive": endpoint0', $files[$this->module('show')]);
        self::assertStringContainsString('"new_name": endpoint1', $files[$this->module('show')]);
        self::assertStringNotContainsString('hidden', $files[$this->module('show')]);
        $exports = $files[str_replace('\\', '/', ModuleController::class) . '.ts'];
        self::assertStringContainsString("export { default } from './ModuleController/__invoke'", $exports);
        foreach (['new', 'delete', 'show'] as $method) {
            self::assertStringContainsString(
                "export { default as $method } from './ModuleController/$method'",
                $exports,
            );
        }
        self::assertStringNotContainsString('#liaison-runtime', $exports);
        self::assertStringContainsString(
            '"redirect", "delete", false, "item_delete">',
            $files[$this->module('delete')],
        );
        self::assertStringContainsString('"bodyless":true', $files[$this->module('delete')]);
    }

    public function testDownloadAndUploadMetadata(): void
    {
        $routes = new RouteCollection();
        foreach (['binary', 'stream'] as $method) {
            $routes->add($method, $this->route($method));
        }
        foreach (['upload', 'withPayload'] as $method) {
            $routes->add($method, $this->route($method)->setMethods(['POST'])->setDefault('_format', 'json'));
        }
        $files = (new ContractGenerator())->generate($routes);
        foreach (['binary', 'stream'] as $method) {
            self::assertStringContainsString('"kind":"download"', $files[$this->module($method)]);
        }
        $upload = $files[$this->module('upload')];
        self::assertStringContainsString('"kind":"mutation"', $upload);
        self::assertStringContainsString('"uploads":{"photo":false,"images":true,"others":true}', $upload);
        self::assertStringContainsString('"filesOnly":true', $upload);
        self::assertStringNotContainsString('bodyless', $upload);
        $combined = $files[$this->module('withPayload')];
        self::assertStringContainsString('"uploads":{"image":false}', $combined);
        self::assertStringNotContainsString('filesOnly', $combined);
        self::assertStringNotContainsString('bodyless', $combined);
    }

    public function testUploadsRequireAParameterThatCanReceiveFiles(): void
    {
        $routes = new RouteCollection();
        $routes->add('invalid', $this->route('invalidUpload')->setMethods(['POST'])->setDefault('_format', 'json'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('$image: Use UploadedFile');
        (new ContractGenerator())->generate($routes);
    }

    public function testUploadsRejectNonPostAndListPayloads(): void
    {
        $routes = new RouteCollection();
        $routes->add('patch', $this->route('upload')->setMethods(['PATCH'])->setDefault('_format', 'json'));
        $routes->add('list', $this->route('withList')->setMethods(['POST'])->setDefault('_format', 'json'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('~list payload with file uploads.*Use POST for file uploads~s');
        (new ContractGenerator())->generate($routes);
    }

    public function testLocaleHintsIncludeOnlyResolvableParentFallbacks(): void
    {
        $routes = new RouteCollection();
        $routes->add('item.fr', $this->route()->setDefault('_canonical_route', 'item')->setDefault('_locale', 'fr'));
        $family = (new Discovery())->discover($routes)['item'];
        $transport = Transport::forFamily($family);
        self::assertInstanceOf(Transport::class, $transport);
        $source = EndpointDefinition::render($family, $transport, 'endpoint', 'unknown', ['de', 'fr_CA']);
        self::assertStringContainsString('true, "item", "fr" | "fr_CA">', $source);

        $routes = new RouteCollection();
        $routes->add('free', $this->route()->setPath('/{_locale}/items/{id}'));
        $source = (new ContractGenerator())->generate($routes, 'en', ['en', 'fr']);
        self::assertStringContainsString('true, "free", string>', $source[$this->module('show')]);
    }

    public function testServiceIdAndOptOutWithoutLeakingControllerDefaults(): void
    {
        $routes = new RouteCollection();
        $route = $this
            ->route()
            ->setDefault('_controller', 'catalog.browser::show')
            ->setDefault('_liaison', '1')
            ->setDefault('internal', 'never_export')
            ->setOption('liaison_controller', ModuleController::class . '::show');
        $routes->add('catalog_show', $route);
        $routes->add('legacy', $this->route()->setDefault('_liaison', 'false'));
        $routes->add('hidden', $this->route()->setOption('expose', 'false'));
        $files = (new ContractGenerator())->generate($routes);
        $source = $files[$this->module('show')];
        self::assertStringContainsString('catalog_show', $source);
        self::assertStringNotContainsString('never_export', $source);
        self::assertStringNotContainsString('legacy', $source);
        self::assertStringNotContainsString('hidden', $source);
        self::assertSame('catalog.browser::show', $route->getDefault('_controller'));
    }

    public function testUnsupportedVerbsRejectTheExport(): void
    {
        $routes = new RouteCollection();
        $routes->add('options', $this->route()->setMethods(['OPTIONS']));
        $routes->add('mixed', $this->route()->setMethods(['GET', 'POST']));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches(
            '~GET\|POST /items/\{id\}.*OPTIONS /items/\{id\}.*Declare one HTTP method~s',
        );
        (new ContractGenerator())->generate($routes);
    }

    public function testRegisteredSubclassAndIndependentSliceTypes(): void
    {
        $routes = new RouteCollection();
        $routes->add('compare', $this
            ->route()
            ->setDefault('_controller', [SliceController::class, 'compare'])
            ->setDefault('_format', 'json'));
        $layout = new ProjectLayout('ui', ['tests/*/Frontend'], ['ui/pages', 'features/*/Views']);
        $generator = new ContractGenerator($layout, dirname(__DIR__, 2));
        $files = $generator->generate($routes, defaultLocale: 'nl');
        $base = str_replace('\\', '/', __NAMESPACE__);
        self::assertStringContainsString(
            'tests/Generation/ModulesTest.php:',
            $files["$base/SliceController/compare.ts"],
        );
        self::assertArrayHasKey("$base/Frontend/Blog/Feed.ts", $files);
        self::assertStringContainsString(
            "[/^\\.\\/features\\/([^\\/]+)\\/Views\\//, "
            . "import.meta.glob<DefineComponent>('./features/*/Views/**/*.vue', {base: '../..', import: 'default'})]",
            $files['context.ts'],
        );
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
        try {
            (new ContractGenerator())->generate($routes);
            self::fail('Expected invalid exports to stop generation.');
        } catch (LogicException $error) {
            foreach (['get_body', 'write_both', 'opaque', 'two_verbs'] as $name) {
                self::assertStringContainsString("($name), tests/Generation/ModulesTest.php:", $error->getMessage());
            }
            self::assertStringContainsString('RedirectResponse for useForm', $error->getMessage());
        }
    }

    public function testRejectsConflictingDefaultExportsWithLocation(): void
    {
        $routes = new RouteCollection();
        $routes->add('item', $this->route('__invoke'));
        $routes->add('fallback', $this->route('default'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ModuleController::default (tests/Generation/ModulesTest.php:');
        (new ContractGenerator())->generate($routes);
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
        (new ContractGenerator())->generate($routes);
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

    public function new(): Response
    {
        throw new LogicException();
    }

    public function delete(#[MapQueryParameter] bool $hard): RedirectResponse
    {
        throw new LogicException();
    }

    public function binary(): BinaryFileResponse
    {
        throw new LogicException();
    }

    public function stream(): StreamedResponse
    {
        throw new LogicException();
    }

    public function upload(
        #[MapUploadedFile(name: 'photo')]
        UploadedFile $image,
        #[MapUploadedFile]
        ?array $images,
        #[MapUploadedFile]
        UploadedFile ...$others,
    ): void {
        throw new LogicException();
    }

    public function invalidUpload(#[MapUploadedFile] int $image): void
    {
        throw new LogicException();
    }

    public function withPayload(#[MapRequestPayload] Billing\View $body, #[MapUploadedFile] UploadedFile $image): void
    {
        throw new LogicException();
    }

    public function withList(
        #[MapRequestPayload(type: Comparison::class)]
        array $body,
        #[MapUploadedFile]
        UploadedFile $image,
    ): void {
        throw new LogicException();
    }

    public function default(): Response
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
