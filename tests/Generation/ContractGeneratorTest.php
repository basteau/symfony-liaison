<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\ContractGenerator;
use Basteau\Liaison\Generation\Discovery;
use Basteau\Liaison\Generation\RouteKind;
use Basteau\Liaison\Liaison;
use Basteau\Liaison\ProjectLayout;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;

final class ContractGeneratorTest extends TestCase
{
    private function path(string $class, string $method = ''): string
    {
        return str_replace('\\', '/', $class) . ($method ? '/' . $method : '') . '.d.ts';
    }

    public function testPageRoutesAreIndependentOfRenderExpressions(): void
    {
        $routes = new RouteCollection();
        $routes->add('post_show', $this->route('show', 'GET', '/posts/{id}'));
        $routes->add('post_preview', $this->route('preview', 'GET', '/preview')->setOption('expose', false));
        $routes->add('other', new Route('/other'));
        $files = (new ContractGenerator())->generate($routes);
        $source = $files[$this->path(Blog::class, 'show')];
        self::assertStringContainsString('Blog::show (post_show)', $source);
        self::assertStringContainsString('type Contract = { method: "get"; params: { id: number };', $source);
        self::assertStringNotContainsString('post_preview', implode('', $files));
        self::assertArrayNotHasKey('api.ts', $files);
        self::assertArrayNotHasKey('contracts.ts', $files);
        self::assertStringNotContainsString('Controller', $files['liaison.ts']);
    }

    public function testBindsTheDeclaredInputAndResultToTheCorrectTransport(): void
    {
        $routes = new RouteCollection();
        $routes->add('rename_post', $this->route('rename', 'POST', '/posts/{id}'));
        $routes->add('search_posts', $this->route('search', 'GET', '/search')->setDefault('_format', 'json'));
        $files = (new ContractGenerator())->generate($routes);
        self::assertStringContainsString(
            'export type RenameInput = { newTitle: string }',
            $files[$this->path(Rename::class)],
        );
        self::assertStringContainsString(
            'export type FilterInput = { q?: string; pageSize?: number }',
            $files[$this->path(Filter::class)],
        );
        self::assertStringContainsString(
            'export type History = { entries: Post[] }',
            $files[$this->path(History::class)],
        );
        self::assertStringContainsString(
            'export type Post = { id: string; title: string | null; state: State }',
            $files[$this->path(Post::class)],
        );
        self::assertStringContainsString(
            'export type State = "draft" | "published"',
            $files[$this->path(State::class)],
        );
        self::assertStringContainsString(
            'type Contract = { method: "post"; params: { id: string }; body: RenameInput }',
            $files[$this->path(Blog::class, 'rename')],
        );
        self::assertStringContainsString(
            'type Contract = { method: "get"; query: FilterInput; result: History }',
            $files[$this->path(Blog::class, 'search')],
        );
    }

    public function testDiscoversFrontendDtosAndTheirNestedTypesWithoutAnEndpoint(): void
    {
        $layout = new ProjectLayout(dtos: ['Frontend']);
        $files = (new ContractGenerator($layout, __DIR__))->generate(new RouteCollection());
        self::assertStringContainsString(
            'export type Feed = { posts: Post[] }',
            $files[$this->path(Frontend\Blog\Feed::class)],
        );
        self::assertArrayHasKey($this->path(Post::class), $files);
        self::assertArrayNotHasKey($this->path(Filter::class), $files);
    }

    public function testMissingDtoDirectoryIsReported(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Cannot find 'Fronted'. Check liaison.dto_dirs.");
        (new ContractGenerator(new ProjectLayout(dtos: ['Fronted']), __DIR__))->generate(new RouteCollection());
    }

    public function testInputDefaultsDoNotMakeResultFieldsOptional(): void
    {
        $routes = new RouteCollection();
        $routes->add('filter', $this->route('filter', 'GET', '/filter')->setDefault('_format', 'json'));
        $files = (new ContractGenerator())->generate($routes);
        self::assertStringContainsString(
            'export type FilterInput = { q?: string; pageSize?: number }',
            $files[$this->path(Filter::class)],
        );
        self::assertStringContainsString(
            'export type Filter = { q: string; pageSize: number }',
            $files[$this->path(Filter::class)],
        );
    }

    public function testInputAndOutputRespectTheSerializerNameConverter(): void
    {
        $names = new MetadataAwareNameConverter(
            new ClassMetadataFactory(new AttributeLoader()),
            new CamelCaseToSnakeCaseNameConverter(),
        );
        $routes = new RouteCollection();
        $routes->add('filter', $this->route('filter', 'GET', '/filter')->setDefault('_format', 'json'));
        $files = (new ContractGenerator(names: $names))->generate($routes);
        $source = $files[$this->path(Filter::class)];
        self::assertStringContainsString('type Filter = { q: string; page_size: number }', $source);
        self::assertStringContainsString('type FilterInput = { q?: string; page_size?: number }', $source);
    }

    public function testKeyedQueriesPreserveWireShapeAndRequiredness(): void
    {
        $routes = new RouteCollection();
        $routes->add('lookup', $this->route('lookup', 'GET', '/lookup')->setDefault('_format', 'json'));
        $routes->add('browse', $this->route('browse', 'GET', '/browse'));
        $routes->add('archive', $this->route('archive', 'GET', '/archive'));
        $files = (new ContractGenerator())->generate($routes);
        self::assertStringContainsString(
            'query?: { filter: FilterInput }; result: History',
            $files[$this->path(Blog::class, 'lookup')],
        );
        self::assertStringContainsString(
            ' query: { filter: FilterInput };',
            $files[$this->path(Blog::class, 'browse')],
        );
        self::assertStringContainsString(' query?: FilterInput;', $files[$this->path(Blog::class, 'archive')]);
    }

    public function testQueryScalarsAndPayloadListsUseTheDeclaredWireShape(): void
    {
        $routes = new RouteCollection();
        $routes->add('find', $this->route('find', 'GET', '/find')->setDefault('_format', 'json'));
        $routes->add('recent', $this->route('recent', 'GET', '/recent'));
        foreach (['batch', 'notify'] as $method) {
            $routes->add($method, $this->route($method, 'POST', '/' . $method)->setDefault('_format', 'json'));
        }
        $files = (new ContractGenerator())->generate($routes);
        self::assertStringContainsString(
            '{ "search-term": string; state: State; score?: number; page?: number; active?: boolean }; result: History',
            $files[$this->path(Blog::class, 'find')],
        );
        self::assertStringContainsString(' query?: { status?: Status };', $files[$this->path(Blog::class, 'recent')]);
        self::assertStringStartsWith(
            "export type Status = 0\nexport declare const Status: { readonly Pending: 0 }\n",
            $files[$this->path(Status::class)],
        );
        self::assertSame(
            "export const Status = {\"Pending\":0}\n",
            $files[str_replace('.d.ts', '.js', $this->path(Status::class))],
        );
        self::assertStringContainsString(
            'body: RenameInput[]; result: null',
            $files[$this->path(Blog::class, 'batch')],
        );
        self::assertStringContainsString(
            'query: { notify: boolean }; body: RenameInput; result: null',
            $files[$this->path(Blog::class, 'notify')],
        );
    }

    public function testReportsAPageOnARouteThatInertiaCannotVisit(): void
    {
        $routes = new RouteCollection();
        $routes->add('enrolled', $this->route('browse', 'GET', '/a'));
        $routes->add('forgotten', new Route('/b', ['_controller' => Blog::class . '::browse']));
        $routes->add('deliberate', new Route('/c', ['_controller' => Blog::class . '::browse', '_liaison' => false]));
        $routes->add('twig', new Route('/d', ['_controller' => Blog::class . '::archive']));
        $routes->add('closure', new Route('/e', ['_controller' => static fn(): null => null]));
        $problems = (new Discovery())->unenrolled($routes, [Blog::class . '::browse' => ['Blog/Browse']]);
        self::assertCount(1, $problems);
        self::assertStringContainsString("Route 'forgotten' renders the page 'Blog/Browse'", $problems[0]);
    }

    public function testUnsupportedInputsReportEveryInvalidRoute(): void
    {
        $routes = new RouteCollection();
        foreach (['duplicate', 'filtered', 'combined', 'conflict', 'raw'] as $method) {
            $routes->add($method, $this->route($method, 'GET', '/{id}')->setDefault('_format', 'json'));
        }
        foreach (['xml', 'custom', 'untyped', 'fallback', 'nullable', 'writeFilter'] as $method) {
            $routes->add($method, $this->route($method, 'POST', '/')->setDefault('_format', 'json'));
        }
        try {
            (new ContractGenerator())->generate($routes);
            self::fail('Expected invalid mappings to stop generation.');
        } catch (LogicException $error) {
            foreach (array_keys($routes->all()) as $method) {
                self::assertStringContainsString("Blog::$method ($method)", $error->getMessage());
            }
        }
    }

    public function testRefusesAJsonResponseThatDeclaresNoFormat(): void
    {
        $action = new ReflectionFunction(static fn(): JsonResponse => new JsonResponse());
        self::assertNull(RouteKind::classify('GET', null, $action));

        $either = new ReflectionFunction(static fn(): Response|JsonResponse => new Response());
        self::assertSame(RouteKind::Page, RouteKind::classify('GET', null, $either));
    }

    public function testZeroIsAValidSingleEnumValue(): void
    {
        $routes = new RouteCollection();
        $routes->add('status', $this->route('status', 'GET', '/status')->setDefault('_format', 'json'));
        $files = (new ContractGenerator())->generate($routes);
        self::assertStringStartsWith(
            "export type Status = 0\nexport declare const Status: { readonly Pending: 0 }\n",
            $files[$this->path(Status::class)],
        );
        self::assertSame(
            "export const Status = {\"Pending\":0}\n",
            $files[str_replace('.d.ts', '.js', $this->path(Status::class))],
        );
    }

    public function testListErrorNamesTheDtoFieldAndShowsTheExpectedAnnotation(): void
    {
        $routes = new RouteCollection();
        $routes->add('invalid', $this->route('invalid', 'GET', '/invalid')->setDefault('_format', 'json'));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('InvalidList::$items needs an array type. Annotate it with list<Item>');
        (new ContractGenerator())->generate($routes);
    }

    private function route(string $method, string $verb, string $path): Route
    {
        return new Route(
            $path,
            defaults: ['_controller' => Blog::class . '::' . $method, '_liaison' => true],
            methods: [$verb],
        );
    }
}

enum Status: int
{
    case Pending = 0;
}

enum State: string
{
    case Draft = 'draft';
    case Published = 'published';
}

final readonly class Post
{
    public function __construct(
        public string $id,
        public ?string $title,
        public State $state,
        #[Ignore]
        #[\SensitiveParameter]
        public string $secret,
    ) {}
}

final readonly class History
{
    /** @param list<Post> $entries */
    public function __construct(
        public array $entries,
    ) {}
}

final readonly class Rename
{
    public function __construct(
        #[SerializedName('newTitle')]
        public string $title,
    ) {}
}

final readonly class Filter
{
    public function __construct(
        #[SerializedName('q')]
        public string $query = '',
        public int $pageSize = 10,
    ) {}
}

final readonly class InvalidList
{
    public function __construct(
        public array $items,
    ) {}
}

final class Blog
{
    public function show(int $id, Liaison $liaison): Response
    {
        $props = ['id' => $id];

        return $liaison->render($id ? 'Posts/Show' : 'Posts/Preview', $props);
    }

    public function status(): Status
    {
        return Status::Pending;
    }

    public function invalid(): InvalidList
    {
        throw new LogicException();
    }

    public function preview(Post $post, Liaison $liaison): Response
    {
        return $liaison->render(component: 'Posts/Show', props: ['post' => $post]);
    }

    public function rename(string $id, #[MapRequestPayload] Rename $input): RedirectResponse
    {
        throw new LogicException('Controllers must not run during generation.');
    }

    public function search(#[MapQueryString] Filter $filter): History
    {
        throw new LogicException('Controllers must not run during generation.');
    }

    public function lookup(#[MapQueryString(key: 'filter')] ?Filter $filter): History
    {
        throw new LogicException();
    }

    public function browse(#[MapQueryString(key: 'filter')] Filter $filter): Response
    {
        throw new LogicException();
    }

    public function archive(#[MapQueryString] Filter $filter = new Filter()): Response
    {
        throw new LogicException();
    }

    public function filter(#[MapQueryString] Filter $filter): Filter
    {
        return $filter;
    }

    public function find(
        #[MapQueryParameter(name: 'search-term')]
        string $term,
        #[MapQueryParameter]
        State $state,
        #[MapQueryParameter]
        ?float $score,
        #[MapQueryParameter]
        int $page = 1,
        #[MapQueryParameter]
        bool $active = true,
    ): History {
        throw new LogicException();
    }

    public function recent(#[MapQueryParameter] ?Status $status): Response
    {
        throw new LogicException();
    }

    public function batch(#[MapRequestPayload(acceptFormat: ['json'], type: Rename::class)] array $items): void {}

    public function fallback(#[MapRequestPayload] Rename $input = new Rename('default')): void {}

    public function nullable(#[MapRequestPayload] ?Rename $input): void {}

    public function notify(#[MapQueryParameter] bool $notify, #[MapRequestPayload] Rename $input): void {}

    public function writeFilter(#[MapQueryString(key: 'filter')] Filter $filter): void {}

    public function duplicate(#[MapQueryParameter(name: 'q')] string $term, #[MapQueryParameter] int $q): void {}

    public function filtered(#[MapQueryParameter(filter: FILTER_VALIDATE_INT)] string $term): void {}

    public function combined(#[MapQueryString] Filter $input, #[MapQueryParameter] int $page): void {}

    public function conflict(#[MapQueryParameter(name: 'id')] int $term): void {}

    public function raw(#[MapQueryParameter] array $input): void {}

    public function xml(#[MapRequestPayload(acceptFormat: 'xml')] Rename $input): void {}

    public function custom(#[MapRequestPayload(resolver: 'custom')] Rename $input): void {}

    public function untyped(#[MapRequestPayload] array $items): void {}
}
