<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\DeclarationMap;
use Basteau\Liaison\Generation\DtoFields;
use Basteau\Liaison\Generation\InferredType;
use Basteau\Liaison\Generation\InferredValue;
use Basteau\Liaison\Generation\PageContracts;
use Basteau\Liaison\Generation\PageInference;
use Basteau\Liaison\Generation\TypeModule;
use Basteau\Liaison\Generation\TypeScript;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;

final class PageContractsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/liaison-pages-' . bin2hex(random_bytes(8));
        (new Filesystem())->mkdir($this->root . '/src');
        (new Filesystem())->symlink(dirname(__DIR__, 2) . '/vendor', $this->root . '/vendor');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testRequiredLazyDeferredOptionalMergedAndConditionalProps(): void
    {
        $this->source(<<<'PHP'
            final class Controller
            {
                /** @param list<PageOutput> $items */
                public function show(Liaison $liaison, PageOutput $dto, array $items, bool $flag, ?string $cover): void
                {
                    $deferred = $liaison->defer(fn(): PageOutput => $dto);
                    $optional = $liaison->optional(fn(): ?string => $cover);
                    $props = [
                        'dto' => $dto,
                        'lazy' => fn(): PageOutput => $dto,
                        'nullable' => fn(): ?string => $cover,
                        'deferred' => $deferred,
                        'optional' => $optional,
                        'merged' => $liaison->merge(fn(): array => $items),
                        'deferredMerged' => $liaison->merge($deferred),
                        'optionalMerged' => $liaison->merge($optional),
                        'scroll' => $liaison->scroll(fn(): array => $items, 1, true),
                        'items' => $items,
                        'nested' => ['count' => count($items), 'empty' => []],
                    ];
                    if ($flag) $props['conditional'] = true;
                    $liaison->render(component: 'Projects/Show', props: $props);
                }
            }
            file_put_contents(__DIR__ . '/EXECUTED', 'bad');
            throw new \RuntimeException('Controllers must never be executed.');
            PHP);
        $types = $this->types();
        $files = self::plain((new PageContracts())->generate($this->root, [], $types));
        $page = $files['pages/Projects/Show.d.ts'];
        self::assertStringContainsString('dto: PageOutput', $page);
        self::assertStringContainsString('lazy: PageOutput', $page);
        self::assertStringContainsString('nullable: string | null', $page);
        self::assertStringContainsString('deferred?: PageOutput', $page);
        self::assertStringContainsString('optional?: string | null', $page);
        self::assertStringContainsString('merged: (PageOutput)[]', $page);
        self::assertStringContainsString('deferredMerged?: PageOutput', $page);
        self::assertStringContainsString('optionalMerged?: string | null', $page);
        self::assertStringContainsString('scroll: (PageOutput)[]', $page);
        self::assertStringContainsString('conditional?: true', $page);
        self::assertStringContainsString('nested: { count: number; empty: [] }', $page);
        self::assertFileDoesNotExist($this->root . '/src/EXECUTED');
        $dto = self::plain($types->modules())['Basteau/Liaison/Tests/Generation/PageOutput.d.ts'];
        self::assertStringContainsString('display_name: string', $dto);
        self::assertStringNotContainsString('secret', $dto);
    }

    public function testMergesCallsitesAndConditionalShapesWithoutInventingRequiredFields(): void
    {
        $this->source(<<<'PHP'
            final class Controller
            {
                public function first(Liaison $liaison, bool $flag): void
                {
                    $props = $flag ? ['common' => 1, 'first' => true] : ['common' => 'one'];
                    $liaison->render('Projects/Show', $props);
                }
                public function second(Liaison $liaison): void
                {
                    $liaison->render('Projects/Show', ['common' => null, 'second' => false]);
                }
            }
            PHP);
        $contracts = new PageContracts();
        $files = self::plain($contracts->generate($this->root, ['src'], $this->types()));
        self::assertSame(
            "export type Props = { common: \"one\" | 1 | null; first?: true; second?: false }\n",
            $files['pages/Projects/Show.d.ts'],
        );
        self::assertSame(
            [
                'InferenceFixture\\Controller::first' => ['Projects/Show'],
                'InferenceFixture\\Controller::second' => ['Projects/Show'],
            ],
            $contracts->components,
        );
    }

    public function testFlashMessagesFromEveryActionTypeTheNextPage(): void
    {
        $this->source(<<<'PHP'
            use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
            final class Controller
            {
                private function addFlash(string $type, mixed $message): void {}
                public function save(bool $new, PageOutput $dto): void
                {
                    $this->addFlash('liaison', $new ? ['created' => $dto] : ['saved' => true]);
                    $this->addFlash('success', ['twig' => true]);
                }
                public function notify(FlashBagInterface $flashes, \ArrayObject $other, int $count): void
                {
                    $flashes->add('liaison', "Removed $count items");
                    $flashes->add('notice', ['twig' => true]);
                }
            }
            PHP);
        $files = self::plain((new PageContracts())->generate($this->root, [], $this->types()));
        self::assertStringContainsString(
            "    flashDataType: { created?: PageOutput; message?: string; saved?: true }\n",
            $files['shared.d.ts'],
        );
    }

    public function testSharedImplementationsAreDiscoveredButNotInvoked(): void
    {
        $this->source(<<<'PHP'
            final class Shared implements \Basteau\Liaison\SharedProps
            {
                public function share(\Symfony\Component\HttpFoundation\Request $request): array
                {
                    if ($request->isMethod('GET')) return ['viewer' => fn(): ?string => $request->headers->get('viewer'), 'getOnly' => true];
                    return ['viewer' => fn(): ?string => $request->headers->get('viewer')];
                }
            }
            final class Controller
            {
                public function show(Liaison $liaison): void { $liaison->render('About'); }
            }
            file_put_contents(__DIR__ . '/EXECUTED', 'bad');
            PHP);
        $files = self::plain((new PageContracts())->generate($this->root, [], $this->types()));
        self::assertStringContainsString(
            'SharedProps = { getOnly?: true; viewer: string | null }',
            $files['shared.d.ts'],
        );
        self::assertSame(1, substr_count($files['shared.d.ts'], "declare module '@inertiajs/core'"));
        self::assertSame("export type Props = {  }\n", $files['pages/About.d.ts']);
        self::assertFileDoesNotExist($this->root . '/src/EXECUTED');
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsupported(): iterable
    {
        yield 'dynamic name' => [
            'public function show(Liaison $liaison, string $name): void { $liaison->render($name); }',
            'static, safe component name',
        ];
        yield 'traversal name' => [
            'public function show(Liaison $liaison): void { $liaison->render("../Secret"); }',
            'static, safe component name',
        ];
        yield 'unknown value' => [
            'public function show(Liaison $liaison, mixed $value): void { $liaison->render("Show", ["value" => $value]); }',
            "prop 'value' has no known type",
        ];
        yield 'dynamic shape' => [
            'public function show(Liaison $liaison, array $props): void { $liaison->render("Show", $props); }',
            'statically known array shape',
        ];
        yield 'reserved' => [
            'public function show(Liaison $liaison): void { $liaison->render("Show", ["errors" => []]); }',
            'reserved prop',
        ];
        yield 'numeric key' => [
            'public function show(Liaison $liaison): void { $liaison->render("Show", [1]); }',
            'reserved prop',
        ];
        yield 'nested closure' => [
            'public function show(Liaison $liaison): void { $liaison->render("Show", ["nested" => ["lazy" => fn(): int => 1]]); }',
            "prop 'nested' contains a closure",
        ];
        yield 'nested deferred prop' => [
            'public function show(Liaison $liaison): void { $liaison->render("Show", ["nested" => ["late" => $liaison->defer(fn(): int => 1)]]); }',
            "prop 'nested' contains a closure or a call such as defer()",
        ];
        yield 'every unknown value' => [
            'public function show(Liaison $liaison, mixed $value): void { $liaison->render("Show", ["first" => $this->missing(), "second" => $value]); }',
            "prop 'second' has no known type",
        ];
        yield 'undefined method' => [
            'public function show(Liaison $liaison): void { $liaison->render("Show", ["broken" => $this->missing()]); }',
            "prop 'broken' has a value that phpstan cannot resolve",
        ];
    }

    #[DataProvider('unsupported')]
    public function testUnsupportedContractsFailWithTheirSourceLocation(string $method, string $message): void
    {
        $this->source("final class Controller { $method }");
        try {
            (new PageContracts())->generate($this->root, [], $this->types());
            self::fail('Expected inference to fail.');
        } catch (LogicException $error) {
            self::assertStringContainsString('src/Controller.php:', $error->getMessage());
            self::assertStringContainsString($message, $error->getMessage());
        }
    }

    public function testLeavesUnrelatedFindingsToTheApplication(): void
    {
        $this->source(<<<'PHP'
            class Unrelated
            {
                public static function create(): static { return new static(); }
                /** @phpstan-ignore property.unused */
                private int $kept = 1;
                public function broken(): void { $this->missing(); }
            }
            final class Controller
            {
                public function show(Liaison $liaison): void { $liaison->render('About', ['name' => 'Ada']); }
            }
            PHP);
        self::assertSame(
            "export type Props = { name: \"Ada\" }\n",
            self::plain((new PageContracts())->generate($this->root, [], $this->types()))['pages/About.d.ts'],
        );
    }

    public function testSharedPageAndProviderCollisionsAreRejected(): void
    {
        $provider = <<<'PHP'
            final class Shared implements \Basteau\Liaison\SharedProps
            {
                public function share(\Symfony\Component\HttpFoundation\Request $request): array
                { return ['viewer' => 'name']; }
            }
            PHP;
        $this->source($provider . <<<'PHP'
            final class Controller {
                public function show(Liaison $liaison): void { $liaison->render('Show', ['viewer' => 'other']); }
            }
            PHP);
        try {
            (new PageContracts())->generate($this->root, [], $this->types());
            self::fail('Expected a shared/page collision.');
        } catch (LogicException $error) {
            self::assertStringContainsString("collides with shared prop 'viewer'", $error->getMessage());
        }
        $this->source($provider . str_replace('class Shared ', 'class OtherShared ', $provider));
        $this->expectExceptionMessage("shared prop 'viewer' is defined by multiple");
        (new PageContracts())->generate($this->root, [], $this->types());
    }

    public function testSourceEditsAndSyntaxErrorsAreNotHidden(): void
    {
        $this->source(
            'final class Controller { public function show(Liaison $liaison): void { $liaison->render("First"); } }',
        );
        $inference = new PageInference();
        self::assertSame('First', $inference->collect($this->root, [])['renders'][0]->name);
        $this->source(
            'final class Controller { public function show(Liaison $liaison): void { $liaison->render("AfterEdit"); } }',
        );
        self::assertSame('AfterEdit', $inference->collect($this->root, [])['renders'][0]->name);
        $this->source('function broken( { $liaison->render("AfterEdit");');
        $this->expectExceptionMessage('Syntax error');
        $inference->collect($this->root, []);
    }

    #[RunInSeparateProcess]
    public function testFindsRendersThroughOtherFiles(): void
    {
        // Autoload the application like Composer does, on top of this package's dependencies.
        $filesystem = new Filesystem();
        $vendor = dirname(__DIR__, 2) . '/vendor';
        $filesystem->remove("$this->root/vendor");
        $filesystem->symlink("$vendor/bin", "$this->root/vendor/bin");
        $filesystem->dumpFile("$this->root/vendor/autoload.php", <<<PHP
            <?php
            spl_autoload_register(static function (string \$class): void {
                is_file(\$file = '$this->root/src/' . substr(strrchr(\$class, '\\\\') ?: '', 1) . '.php') && require \$file;
            });
            return require '$vendor/autoload.php';
            PHP);
        $file = fn(string $name, string $source): int|false => file_put_contents(
            "$this->root/src/$name.php",
            "<?php\nnamespace InferenceFixture;\n$source",
        );
        $file('Base', 'abstract class Base { protected \Basteau\Liaison\Liaison $pages; }');
        $file(
            'Inherited',
            'final class Inherited extends Base { function show() { $this->pages->render(self::PAGE); } const PAGE = "Inherited"; }',
        );
        $file(
            'RendersPage',
            'trait RendersPage { function show() { $this->pages -> render("FromTrait", ["title" => $this->title()]); } }',
        );
        $file('Nested', 'trait Nested { use RendersPage; }');
        $file(
            'UsesTrait',
            'final class UsesTrait extends Base { use Nested; private function title(): int { return 1; } }',
        );
        $file(
            'SharesViewer',
            'trait SharesViewer { public function share($request): array { return ["viewer" => 1]; } }',
        );
        $file('AppProps', 'interface AppProps extends \Basteau\Liaison\SharedProps {}');
        $file('SharedBase', 'abstract class SharedBase implements AppProps { use SharesViewer; }');
        $file('Viewer', 'final class Viewer extends SharedBase {}');
        require "$this->root/vendor/autoload.php";
        // A broken file that renders only Twig templates is none of our business.
        $file('Legacy', 'final class Legacy { function show($twig) { $twig->render("legacy.html.twig"); }');
        self::assertSame(
            ['pages/FromTrait.d.ts', 'pages/Inherited.d.ts', 'props.ts', 'shared.d.ts'],
            array_keys(
                $files = self::plain((new PageContracts())->generate(
                    $this->root,
                    [],
                    $this->types(),
                    ['InferenceFixture\\Viewer'],
                )),
            ),
        );
        self::assertStringContainsString('title: number', $files['pages/FromTrait.d.ts']);
        self::assertStringContainsString('viewer: 1', $files['shared.d.ts']);
    }

    public function testAppsWithoutPagesSkipTheAnalysis(): void
    {
        $this->source('final class Controller { public function show(): void {} }');
        self::assertSame(
            ['props.ts', 'shared.d.ts'],
            array_keys((new PageContracts())->generate($this->root, [], $this->types())),
        );
        self::assertDirectoryDoesNotExist($this->root . '/var');
    }

    public function testOnlyRegisteredSharedProvidersAreIncludedAndMissingProvidersFail(): void
    {
        $this->source(<<<'PHP'
            abstract class SharedBase implements \Basteau\Liaison\SharedProps
            {
                public function share(\Symfony\Component\HttpFoundation\Request $request): array
                { return ['viewer' => 'name']; }
            }
            final class Registered extends SharedBase {}
            final class Unregistered implements \Basteau\Liaison\SharedProps
            {
                public function share(\Symfony\Component\HttpFoundation\Request $request): array
                { return ['unregistered' => true]; }
            }
            PHP);
        $contracts = new PageContracts();
        $files = self::plain($contracts->generate($this->root, [], $this->types(), ['InferenceFixture\\Registered']));
        self::assertStringContainsString('viewer: "name"', $files['shared.d.ts']);
        self::assertStringNotContainsString('unregistered', $files['shared.d.ts']);
        $empty = self::plain($contracts->generate($this->root, [], $this->types(), []));
        self::assertStringContainsString('SharedProps = {  }', $empty['shared.d.ts']);
        $this->expectExceptionMessage("Registered SharedProps implementation 'MissingProvider' was not found");
        $contracts->generate($this->root, [], $this->types(), ['MissingProvider']);
    }

    public function testUnknownSerializerFieldsAreReportedForGenerationToReject(): void
    {
        $types = $this->types();
        (new InferredType(
            $types,
            new TypeModule('pages/Show.d.ts', 'Props'),
            static fn(string $problem): string => $problem,
        ))->of(InferredValue::from(['class' => UnknownPageOutput::class]));
        self::assertNotEmpty($types->problems);
        self::assertStringContainsString('UnknownPageOutput', implode("\n", $types->problems));
    }

    #[RunInSeparateProcess]
    public function testRealSymfonyFixture(): void
    {
        $root = dirname(__DIR__, 2) . '/fixtures/app';
        require $root . '/vendor/autoload.php';
        $types = $this->types($root);
        $files = self::plain((new PageContracts())->generate($root, ['src'], $types));
        self::assertSame(
            ['pages/About.d.ts', 'pages/Projects/Index.d.ts', 'pages/Projects/Show.d.ts', 'props.ts', 'shared.d.ts'],
            array_keys($files),
        );
        self::assertStringContainsString('activity?: ActivityList', $files['pages/Projects/Show.d.ts']);
        self::assertStringContainsString('cover: string | null', $files['pages/Projects/Show.d.ts']);
        self::assertStringContainsString('project: ProjectView', $files['pages/Projects/Show.d.ts']);
        self::assertStringContainsString('viewer: string | null', $files['shared.d.ts']);
        self::assertArrayHasKey('App/Dto/Frontend/ProjectView.d.ts', $types->modules());
    }

    /**
     * Leave out the PHP locations.
     *
     * @param array<string, string> $files
     * @return array<string, string>
     */
    private static function plain(array $files): array
    {
        return array_map(DeclarationMap::strip(...), $files);
    }

    private function source(string $source): void
    {
        file_put_contents(
            $this->root . '/src/Controller.php',
            "<?php\nnamespace InferenceFixture;\nuse Basteau\\Liaison\\Liaison;\nuse Basteau\\Liaison\\Tests\\Generation\\PageOutput;\n"
            . $source,
        );
    }

    private function types(?string $root = null): TypeScript
    {
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        return new TypeScript(
            $root ?? $this->root,
            new DtoFields($metadata),
            new MetadataAwareNameConverter($metadata),
        );
    }
}

final class UnknownPageOutput
{
    public mixed $value;
}
