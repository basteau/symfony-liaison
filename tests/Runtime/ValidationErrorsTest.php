<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Runtime\MappedInput;
use Basteau\Liaison\Runtime\ValidationErrors;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ValidationErrorsTest extends TestCase
{
    public function testCollectsTranslatedMessagesPerPublicPathIncludingFormErrors(): void
    {
        $dto = (object) [
            'members' => [
                new class {
                    #[SerializedName('email')]
                    public string $emailAddress = '';
                },
            ],
        ];
        $failure = new ValidationFailedException($dto, new ConstraintViolationList([
            new ConstraintViolation('Required', null, [], $dto, 'members[0].emailAddress', ''),
            new ConstraintViolation('Invalid', null, [], $dto, 'members[0].emailAddress', ''),
            new ConstraintViolation('Invalid team', null, [], $dto, '', null),
        ]));
        $names = new MetadataAwareNameConverter(new ClassMetadataFactory(new AttributeLoader()));

        self::assertSame(
            [
                'members.0.email' => ['Required', 'Invalid'],
                '_form' => ['Invalid team'],
            ],
            ValidationErrors::messages($failure, $names),
        );
        $input = MappedInput::forController(new ReflectionFunction(static function (
            #[MapQueryString(key: 'filter')]
            ValidationTeam $team,
        ): void {}), 'GET');
        self::assertInstanceOf(MappedInput::class, $input);
        self::assertSame(
            [
                'filter.members.0.email' => ['Required', 'Invalid'],
                '_form' => ['Invalid team'],
            ],
            ValidationErrors::messages($failure, $names, $input),
        );
    }

    public function testDeclaredNestedTypesSurviveNullAndUninitializedValuesAndMissingListItems(): void
    {
        $dto = new ValidationTeam();
        $paths = [
            'leader.emailAddress' => 'leader.email',
            'missing.emailAddress' => 'missing.email',
            'members[3].emailAddress' => 'team_members.3.email',
            'roles[teamLead].emailAddress' => 'roles.teamLead.email',
        ];
        $names = new MetadataAwareNameConverter(new ClassMetadataFactory(new AttributeLoader()));
        foreach ($paths as $path => $expected) {
            $failure = new ValidationFailedException($dto, new ConstraintViolationList([
                new ConstraintViolation('Required', null, [], $dto, $path, null),
            ]));
            self::assertSame([$expected => ['Required']], ValidationErrors::messages($failure, $names));
        }
    }

    public function testMissingRootUsesTheMappedDtoAndWirePathsAreNotNormalizedTwice(): void
    {
        $input = MappedInput::forController(new ReflectionFunction(static function (
            #[MapRequestPayload]
            ValidationTeam $input,
        ): void {}), 'POST');
        self::assertInstanceOf(MappedInput::class, $input);
        $names = new MetadataAwareNameConverter(new ClassMetadataFactory(new AttributeLoader()));
        $failure = new ValidationFailedException(null, new ConstraintViolationList([
            new ConstraintViolation('Required', null, [], null, 'team_members[1].email', null),
            new ConstraintViolation('Again', null, [], null, 'members[1].emailAddress', null),
        ]));
        self::assertSame(
            ['team_members.1.email' => ['Required', 'Again']],
            ValidationErrors::messages($failure, $names, input: $input),
        );
    }

    public function testMissingRootListUsesThePayloadElementType(): void
    {
        $input = MappedInput::forController(new ReflectionFunction(static function (
            #[MapRequestPayload(type: ValidationMember::class)]
            array $input,
        ): void {}), 'POST');
        self::assertInstanceOf(MappedInput::class, $input);
        $failure = new ValidationFailedException(null, new ConstraintViolationList([
            new ConstraintViolation('Required', null, [], null, '[2].emailAddress', null),
        ]));
        $names = new MetadataAwareNameConverter(new ClassMetadataFactory(new AttributeLoader()));
        self::assertSame(['2.email' => ['Required']], ValidationErrors::messages($failure, $names, input: $input));
    }

    public function testFallbackNameConverterDoesNotRenameCollectionKeys(): void
    {
        $dto = new ValidationTeam();
        $failure = new ValidationFailedException($dto, new ConstraintViolationList([
            new ConstraintViolation('Required', null, [], $dto, 'roles[teamLead].emailAddress', null),
        ]));
        self::assertSame(
            ['roles.teamLead.email_address' => ['Required']],
            ValidationErrors::messages($failure, new CamelCaseToSnakeCaseNameConverter()),
        );
        self::assertSame(['roles.teamLead.emailAddress' => ['Required']], ValidationErrors::messages($failure, null));
    }

    public function testUploadParameterUsesTheConfiguredFormFieldWithoutDtoNames(): void
    {
        $input = MappedInput::forController(new ReflectionFunction(static function (
            #[MapRequestPayload]
            ValidationTeam $input,
            #[MapUploadedFile(name: 'profilePhoto')]
            ?UploadedFile $leader,
        ): void {}), 'POST');
        self::assertInstanceOf(MappedInput::class, $input);
        $errors = new ConstraintViolationList([
            new ConstraintViolation('Required', null, [], null, 'leader', null),
        ]);
        $failure = new ValidationFailedException(new UploadedFile(__FILE__, 'file', test: true), $errors);
        self::assertSame(
            ['profilePhoto' => ['Required']],
            ValidationErrors::messages($failure, new CamelCaseToSnakeCaseNameConverter(), input: $input),
        );
        $missing = new ValidationFailedException(null, new ConstraintViolationList([
            new ConstraintViolation('Required', null, [], null, 'profilePhoto', null),
        ]));
        self::assertSame(
            ['profilePhoto' => ['Required']],
            ValidationErrors::messages($missing, new CamelCaseToSnakeCaseNameConverter(), input: $input),
        );
        self::assertSame(
            ['leader' => ['Required']],
            ValidationErrors::messages(new ValidationFailedException(new ValidationTeam(), $errors), null, $input),
        );
    }
}

final class ValidationTeam
{
    /** @var list<ValidationMember> */
    #[SerializedName('team_members')]
    public array $members = [];

    /** @var array<string, ValidationMember> */
    public array $roles = [];

    public ?ValidationMember $leader = null;
    public ValidationMember $missing;
}

final class ValidationMember
{
    #[SerializedName('email')]
    public string $emailAddress;
}
