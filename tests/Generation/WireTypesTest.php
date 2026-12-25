<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\ContractGenerator;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

final class WireTypesTest extends TestCase
{
    public function testTranslatesDatesUnionsMapsListsAndShapes(): void
    {
        self::assertSame(
            [
                'created' => 'string',
                'code' => 'number | string',
                'totals' => 'Record<string, number>',
                'gaps' => '(Post | null)[] | null',
                'posts' => 'Post[]',
                'grid' => 'number[][]',
                'point' => '{ x: number; "y-axis"?: number }',
                'pair' => '[number, string]',
                'state' => 'State | null',
            ],
            $this->fields('wide', 'Wide'),
        );
    }

    public function testMissingNullableInputsAreOptional(): void
    {
        self::assertSame(
            [
                'title' => 'string',
                'note?' => 'string | null',
                'page?' => 'number',
                'slug?' => 'string',
            ],
            $this->fields('save', 'DraftInput'),
        );
    }

    public function testOutputFieldsMatchTheSerializer(): void
    {
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $normalizer = new ObjectNormalizer($metadata, new MetadataAwareNameConverter($metadata));
        /** @var array<string, mixed> $serialized */
        $serialized = (new Serializer([$normalizer]))->normalize(new Accessors());

        $fields = $this->fields('accessors', 'Accessors');
        self::assertEqualsCanonicalizing(array_keys($serialized), array_keys($fields));
        // Symfony prefers a getter over the public property with the same name.
        self::assertSame('number', $fields['both']);
        self::assertSame('string[]', $fields['secretNotes']);
    }

    public function testRouteParametersAcceptTheValuesOfAnEnum(): void
    {
        $files = $this->generate('byState', 'GET', '/posts/{state}');
        self::assertStringContainsString('Endpoint<{ state: State }', $files[$this->path('Gallery/byState')]);
        self::assertStringContainsString('import type { State }', $files[$this->path('Gallery/byState')]);
    }

    public function testUploadsJoinTheMappedBody(): void
    {
        $files = $this->generate('upload', 'POST');
        self::assertStringContainsString(
            'DraftInput & { photo?: File | null; pages: File[]; extras?: File[]; copies?: File[] }',
            $files[$this->path('Gallery/upload')],
        );
    }

    public function testJsonResultsCanBeListsOrEmpty(): void
    {
        self::assertStringContainsString(
            'undefined, Post[], "query"',
            $this->generate('posts')[$this->path('Gallery/posts')],
        );
        self::assertStringContainsString(
            'undefined, null, "query"',
            $this->generate('nothing')[$this->path('Gallery/nothing')],
        );
    }

    public function testReportsEveryUnsupportedTypeAtOnce(): void
    {
        try {
            $this->generate('broken');
            self::fail('Expected unsupported types.');
        } catch (LogicException $error) {
            $class = Broken::class;
            self::assertStringContainsString(
                "- tests/Generation/WireTypesTest.php: $class::\$items needs an array type.",
                $error->getMessage(),
            );
            self::assertStringContainsString("$class::\$callback uses 'Closure'", $error->getMessage());
            self::assertStringContainsString("$class::\$untyped needs a PHP type", $error->getMessage());
            self::assertStringContainsString("$class::\$extra uses 'mixed'", $error->getMessage());
        }
    }

    /** @return array<string, string> The TypeScript type of each field, by field name. */
    private function fields(string $action, string $export): array
    {
        $files = $this->generate($action, $action === 'save' ? 'POST' : 'GET');
        $source = implode('', array_filter($files, static fn(string $file): bool => str_contains(
            $file,
            "export type $export = ",
        )));
        self::assertSame(1, preg_match("/export type $export = \\{ (.*) \\}\n/", $source, $match), $source);
        // Split on "; " outside a nested shape.
        $fields = [];
        foreach (preg_split('/; (?![^{]*\})/', $match[1]) ?: [] as $field) {
            [$name, $type] = explode(': ', $field, 2);
            $fields[$name] = $type;
        }

        return $fields;
    }

    /** @return array<string, string> */
    private function generate(string $action, string $verb = 'GET', string $url = '/'): array
    {
        $routes = new RouteCollection();
        $routes->add(
            $action,
            new Route(
                $url,
                ['_controller' => Gallery::class . "::$action", '_liaison' => true]
                + ($verb === 'GET' && $url === '/' ? ['_format' => 'json'] : []),
                methods: [$verb],
            ),
        );

        return (new ContractGenerator(projectDir: dirname(__DIR__, 2)))->generate($routes);
    }

    private function path(string $name): string
    {
        return str_replace('\\', '/', __NAMESPACE__) . "/$name.ts";
    }
}

final class Wide
{
    public \DateTimeImmutable $created;
    public int|string $code;
    /** @var array<string, int> */
    public array $totals;
    /** @var list<?Post>|null */
    public ?array $gaps;
    /** @var Post[] */
    public array $posts;
    /** @var list<list<int>> */
    public array $grid;
    /** @var array{x: int, 'y-axis'?: float} */
    public array $point;
    /** @var array{int, string} */
    public array $pair;
    public ?State $state;
}

final class Draft
{
    private string $slug = '';

    public function __construct(
        public string $title,
        public ?string $note,
        public int $page = 1,
        #[Ignore]
        public string $internal = 'server-only',
    ) {}

    public function setSlug(string $slug): void
    {
        $this->slug = $slug;
    }

    public function hasContent(): bool
    {
        return $this->slug !== '';
    }
}

final class Accessors
{
    public string $both = '';
    #[Ignore]
    public string $ignored = '';
    protected string $internal = '';

    public function __construct(
        private string $title = 'Private with a method',
        public readonly int $id = 1,
    ) {}

    public function title(): string
    {
        return $this->title . $this->internal;
    }

    public function getBoth(): int
    {
        return 1;
    }

    /** @return list<string> */
    public function getSecretNotes(): array
    {
        return [];
    }

    public function isPublished(): bool
    {
        return true;
    }

    public function hasMembers(): bool
    {
        return true;
    }

    public function getURL(): string
    {
        return '';
    }

    #[SerializedName('label')]
    public function getName(): string
    {
        return '';
    }

    #[Ignore]
    public function getToken(): string
    {
        return '';
    }

    public function getPage(int $number): int
    {
        return $number;
    }

    public function publish(): void {}
}

final class Broken
{
    public $untyped;
    public mixed $extra;

    public function __construct(
        public array $items,
        public \Closure $callback,
    ) {}
}

final class Gallery
{
    public function wide(): Wide
    {
        throw new LogicException();
    }

    public function save(#[MapRequestPayload] Draft $draft): RedirectResponse
    {
        throw new LogicException();
    }

    /**
     * @param list<UploadedFile> $pages
     * @param list<UploadedFile>|null $extras
     */
    public function upload(
        #[MapRequestPayload]
        Draft $draft,
        #[MapUploadedFile(name: 'photo')]
        ?UploadedFile $cover,
        #[MapUploadedFile]
        array $pages,
        #[MapUploadedFile]
        ?array $extras,
        #[MapUploadedFile]
        UploadedFile ...$copies,
    ): RedirectResponse {
        throw new LogicException();
    }

    /** @return list<Post> */
    public function posts(): array
    {
        throw new LogicException();
    }

    public function nothing(): void {}

    public function accessors(): Accessors
    {
        throw new LogicException();
    }

    public function byState(State $state): Response
    {
        throw new LogicException();
    }

    public function broken(): Broken
    {
        throw new LogicException();
    }
}
