<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\ContractGenerator;
use Basteau\Liaison\ProjectLayout;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final class FormFieldsTest extends TestCase
{
    public function testAttributesFollowTheTypeAndItsConstraints(): void
    {
        self::assertSame(
            [
                'title: { name: "title", minlength: 2, maxlength: 80, required: true }',
                // An empty string satisfies a plain string property, so the browser must accept it too.
                'summary: { name: "summary" }',
                'contact: { name: "contact", type: "email" }',
                'site: { name: "site", type: "url" }',
                // Symfony accepts "//example.org", but the browser doesn't.
                'mirror: { name: "mirror" }',
                'emoji: { name: "emoji" }',
                'either: { name: "either" }',
                'admin: { name: "admin" }',
            ],
            $this->fields('plain'),
        );
        self::assertSame(
            [
                // An empty control isn't an integer, even with a default.
                'seats: { name: "seats", type: "number", required: true, min: 1, max: 10 }',
                'limit: { name: "limit", type: "number" }',
                'budget: { name: "budget", type: "number", required: true }',
                'price: { name: "price", type: "number", step: "any", required: true, min: 0.5 }',
                'published: { name: "published", type: "checkbox" }',
                'terms: { name: "terms", type: "checkbox", required: true }',
                'level: { name: "level", required: true }',
                'mood: { name: "mood" }',
                'due: { name: "due", required: true }',
            ],
            $this->fields('typed'),
        );
    }

    public function testNestedControlsUseTheNamesOfTheirErrors(): void
    {
        self::assertSame(
            [
                'address: { city: { name: "address.city", required: true } }',
                // Symfony doesn't validate an object without Valid, but still converts its types.
                'billing: { city: { name: "billing.city" } }',
                'team_members: (index: number) => ({ '
                    . 'email: { name: `team_members.${index}.email`, required: true }, '
                    . 'phones: (index2: number) => ({ '
                    . 'number: { name: `team_members.${index}.phones.${index2}.number`, type: "number", required: true } '
                    . '}) })',
                'labels: (key: string) => ({ name: `labels.${key}` })',
                'tags: { name: "tags[]" }',
            ],
            $this->fields('nested'),
        );
    }

    public function testUploadsDescribeTheirFiles(): void
    {
        self::assertSame(
            [
                'city: { name: "city", required: true }',
                'photo: { name: "photo", type: "file", required: true, accept: "image/*" }',
                'contract: { name: "contract", type: "file", accept: ".pdf,.txt" }',
                'pages: { name: "pages[]", type: "file", multiple: true }',
            ],
            $this->fields('upload'),
        );
    }

    public function testValidationGroupsSelectTheConstraints(): void
    {
        self::assertContains('admin: { name: "admin", required: true }', $this->fields('grouped'));
        self::assertContains('title: { name: "title" }', $this->fields('grouped'));
    }

    public function testReactSpellsAttributesInCamelCase(): void
    {
        $root = sys_get_temp_dir() . '/liaison-react-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->dumpFile("$root/frontend/pages/About.tsx", '');
        try {
            self::assertContains('title: { name: "title", minLength: 2, maxLength: 80, required: true }', $this->fields(
                'plain',
                $root,
            ));
        } finally {
            $filesystem->remove($root);
        }
    }

    /** @return list<string> */
    private function fields(string $action, string $root = ''): array
    {
        $routes = new RouteCollection();
        $routes->add(
            $action,
            new Route('/', ['_controller' => FormActions::class . "::$action", '_liaison' => true], methods: ['POST']),
        );
        $files = (new ContractGenerator(new ProjectLayout(), $root))->generate($routes);
        $source = $files[str_replace('\\', '/', FormActions::class) . "/$action.ts"];
        self::assertSame(1, preg_match('/\{ fields: \{ (.*) \} \} as const\)$/m', $source, $match), $source);
        // Split between the members of the outer object.
        preg_match_all('/\w+: (?:\(.*?\) => )?(\((?:[^()]|(?1))*\)|\{(?:[^{}]|(?1)|(?R))*\})/', $match[1], $members);

        return $members[0];
    }
}

enum Level: string
{
    case Low = 'low';
}

enum Mood: string
{
    case Unknown = '';
    case Good = 'good';
}

final class PlainForm
{
    #[Assert\Sequentially([new Assert\NotBlank(), new Assert\Length(min: 2, max: 80)])]
    public string $title;
    public string $summary;
    #[Assert\Email]
    public string $contact;
    #[Assert\Url(requireTld: true)]
    public string $site;
    #[Assert\Url(requireTld: true, relativeProtocol: true)]
    public string $mirror;
    #[Assert\Length(max: 5, countUnit: Assert\Length::COUNT_GRAPHEMES)]
    public string $emoji;
    #[Assert\AtLeastOneOf([new Assert\NotBlank(), new Assert\Length(max: 3)])]
    public string $either;
    #[Assert\NotBlank(groups: ['admin'])]
    public string $admin;
}

final class TypedForm
{
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(10)]
    public int $seats = 1;
    public ?int $limit;
    #[Assert\NotNull]
    public ?int $budget;
    #[Assert\Range(min: 0.5)]
    #[Assert\LessThan(100)]
    public float $price;
    public bool $published;
    #[Assert\IsTrue]
    public bool $terms;
    public Level $level;
    public Mood $mood;
    public \DateTimeImmutable $due;
}

final class NestedForm
{
    #[Assert\Valid]
    public Address $address;
    public Address $billing;
    /** @var list<Member> */
    #[SerializedName('team_members')]
    #[Assert\Valid]
    public array $members;
    /** @var array<string, string> */
    public array $labels;
    /** @var list<string> */
    #[Assert\Count(min: 1)]
    public array $tags;
}

final class Address
{
    #[Assert\NotBlank]
    public string $city;
}

final class Member
{
    #[Assert\NotBlank]
    public string $email;
    /** @var list<Phone> */
    public array $phones;
}

final class Phone
{
    public int $number;
}

final class FormActions
{
    public function plain(#[MapRequestPayload] PlainForm $form): RedirectResponse
    {
        return new RedirectResponse('/');
    }

    public function typed(#[MapRequestPayload] TypedForm $form): RedirectResponse
    {
        return new RedirectResponse('/');
    }

    public function grouped(#[MapRequestPayload(validationGroups: ['admin'])] PlainForm $form): RedirectResponse
    {
        return new RedirectResponse('/');
    }

    public function nested(#[MapRequestPayload] NestedForm $form): RedirectResponse
    {
        return new RedirectResponse('/');
    }

    public function upload(
        #[MapRequestPayload]
        Address $address,
        #[MapUploadedFile(new Assert\Image())]
        UploadedFile $photo,
        #[MapUploadedFile(new Assert\File(extensions: ['pdf', 'txt' => 'text/plain']))]
        ?UploadedFile $contract,
        #[MapUploadedFile]
        array $pages,
    ): RedirectResponse {
        return new RedirectResponse('/');
    }
}
