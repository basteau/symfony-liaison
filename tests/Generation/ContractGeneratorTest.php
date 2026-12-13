<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation;

use Kuleuven\Liaison\Generation\ContractGenerator;
use Kuleuven\Liaison\Liaison;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

final class ContractGeneratorTest extends TestCase
{
    public function testDerivesPropsFromEveryRenderWithoutCallingTheController(): void
    {
        $routes = new RouteCollection();
        $routes->add('post_show', $this->route('show', 'GET', '/posts/{id}'));
        $routes->add('post_preview', $this->route('preview', 'GET', '/preview')->setOption('expose', false));
        $routes->add('other', new Route('/other'));
        $files = (new ContractGenerator())->generate($routes);

        self::assertStringContainsString('export type PostsShowProps = { post: Post; history?: History }', $files['contracts.ts']);
        self::assertStringContainsString('export type History = { entries: Post[] }', $files['contracts.ts']);
        self::assertStringContainsString('export type Post = { id: string; title: string | null; state: State }', $files['contracts.ts']);
        self::assertStringContainsString('export type State = "draft" | "published"', $files['contracts.ts']);
        self::assertStringContainsString('GET /posts/{id} (post_show) — ' . Blog::class . '::show', $files['liaison.ts']);
        self::assertStringContainsString('name: "post_show", params: { id: number', $files['liaison.ts']);
        self::assertStringNotContainsString('post_preview', $files['liaison.ts']);
        self::assertStringNotContainsString('other', $files['liaison.ts']);
    }

    public function testBindsTheDeclaredInputAndResultToTheCorrectTransport(): void
    {
        $routes = new RouteCollection();
        $routes->add('rename_post', $this->route('rename', 'POST', '/posts/{id}'));
        $routes->add('search_posts', $this->route('search', 'GET', '/search')->setDefault('_format', 'json'));
        $files = (new ContractGenerator())->generate($routes);

        self::assertStringContainsString('export type RenameInput = { newTitle: string }', $files['contracts.ts']);
        self::assertStringContainsString('export type FilterInput = { q?: string }', $files['contracts.ts']);
        self::assertStringContainsString("export * from './api'", $files['liaison.ts']);
        self::assertStringContainsString("export type * from './contracts'", $files['liaison.ts']);
        self::assertStringContainsString('POST /posts/{id} (rename_post) — ' . Blog::class . '::rename', $files['api.ts']);
        self::assertStringContainsString('useRenamePostForm(initial: Contracts.RenameInput)', $files['api.ts']);
        self::assertStringContainsString('path("rename_post", params)', $files['api.ts']);
        self::assertStringContainsString('Liaison.useRequest<Contracts.FilterInput, Contracts.History>', $files['api.ts']);
        self::assertStringContainsString('path("search_posts")', $files['api.ts']);
    }

    public function testGeneratedRequestsCannotShadowPageHelpers(): void
    {
        $routes = new RouteCollection();
        $routes->add('page', $this->route('search', 'GET', '/search')->setDefault('_format', 'json'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('would shadow usePage');
        (new ContractGenerator())->generate($routes);
    }

    public function testContextIsAValidRequestName(): void
    {
        $routes = new RouteCollection();
        $routes->add('context', $this->route('search', 'GET', '/context')->setDefault('_format', 'json'));
        $api = (new ContractGenerator())->generate($routes)['api.ts'];

        self::assertStringContainsString('export function useContext(', $api);
        self::assertStringContainsString('const { path } = readContext()', $api);
    }

    public function testInputDefaultsDoNotMakeResultFieldsOptional(): void
    {
        $routes = new RouteCollection();
        $routes->add('filter', $this->route('filter', 'GET', '/filter')->setDefault('_format', 'json'));
        $files = (new ContractGenerator())->generate($routes);

        self::assertStringContainsString('export type FilterInput = { q?: string }', $files['contracts.ts']);
        self::assertStringContainsString('export type Filter = { q: string }', $files['contracts.ts']);
        self::assertStringContainsString('Liaison.useRequest<Contracts.FilterInput, Contracts.Filter>', $files['api.ts']);
    }

    public function testKeyedQueriesUseTheWireShapeAndRequireOnlyMandatoryPageQueries(): void
    {
        $routes = new RouteCollection();
        $routes->add('lookup', $this->route('lookup', 'GET', '/lookup')->setDefault('_format', 'json'));
        $routes->add('browse', $this->route('browse', 'GET', '/browse'));
        $routes->add('archive', $this->route('archive', 'GET', '/archive'));
        $files = (new ContractGenerator())->generate($routes);

        self::assertStringContainsString('useLookup(initial: { filter: Contracts.FilterInput })', $files['api.ts']);
        self::assertStringContainsString('name: "browse", params: {', $files['liaison.ts']);
        self::assertStringContainsString('_query: { filter: Contracts.FilterInput }', $files['liaison.ts']);
        self::assertStringContainsString('name: "archive", params?: {', $files['liaison.ts']);
        self::assertStringContainsString('_query?: Contracts.FilterInput', $files['liaison.ts']);
    }

    public function testReportsTheLocationOfDynamicPropsRatherThanGuessing(): void
    {
        $routes = new RouteCollection();
        $routes->add('dynamic', $this->route('dynamic', 'GET', '/dynamic'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/ContractGeneratorTest.php:\d+ .*literal props array/');
        (new ContractGenerator())->generate($routes);
    }

    private function route(string $method, string $verb, string $path): Route
    {
        return new Route(
            $path,
            defaults: ['_controller' => Blog::class . '::' . $method, '_liaison' => true],
            options: ['expose' => true],
            methods: [$verb],
        );
    }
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
        #[Ignore] public string $secret,
    ) {}
}

final readonly class History
{
    /** @param list<Post> $entries */
    public function __construct(public array $entries) {}
}

final readonly class Rename
{
    public function __construct(#[SerializedName('newTitle')] public string $title) {}
}

final readonly class Filter
{
    public function __construct(public string $q = '') {}
}

interface Repository
{
    public function read(int $id): Post;

    public function history(): History;
}

final class Blog
{
    public function show(int $id, Repository $repository, Liaison $liaison): Response
    {
        return $liaison->render('Posts/Show', [
            'post' => $repository->read($id),
            'history' => $liaison->defer(fn(): History => $repository->history()),
        ]);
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

    /** @param array<string, mixed> $props */
    public function dynamic(Liaison $liaison, array $props): Response
    {
        return $liaison->render('Posts/Show', $props);
    }
}
