<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\DeclarationMap;
use Basteau\Liaison\Generation\DtoFields;
use Basteau\Liaison\Generation\TypeScript;
use Basteau\Liaison\Runtime\MappedInput;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Attribute\SerializedPath;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

final class SerializerParityTest extends TestCase
{
    public function testDefaultGroupsNamesNullabilityAndIgnoredFieldsMatchSymfony(): void
    {
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $names = new MetadataAwareNameConverter($metadata);
        $serializer = new Serializer([new ObjectNormalizer($metadata, $names)]);
        $dto = $serializer->denormalize(['display' => 'Ada', 'internal' => 'client'], Profile::class, 'json');
        self::assertSame('server', $dto->internal);
        self::assertSame(['display' => 'Ada', 'note' => null], $serializer->normalize($dto, 'json'));
        self::assertSame(['display' => 'Ada'], $serializer->normalize($dto, 'json', ['groups' => ['preview']]));

        $types = new TypeScript(__DIR__, new DtoFields($metadata), $names);
        $types->dto(Profile::class);
        $types->dto(Profile::class, input: true);
        self::assertSame([], $types->problems);
        self::assertSame(
            "export type Profile = { display: string; note: string | null }\n"
            . "export type ProfileInput = { display: string; note?: string | null }\n",
            DeclarationMap::strip(implode('', $types->modules())),
        );
    }

    public function testOnlyActiveUnsupportedMetadataIsReported(): void
    {
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $types = new TypeScript(__DIR__, new DtoFields($metadata), new MetadataAwareNameConverter($metadata));
        $types->dto(NestedProfile::class);
        self::assertCount(1, $types->problems);
        self::assertStringContainsString('$name: SerializedPath', $types->problems[0]);
        $types->dto(NestedProfile::class, input: true);
        self::assertCount(3, $types->problems);
        self::assertStringContainsString("\$profile: Serializer context 'groups'", implode('', $types->problems));
    }

    public function testMappingDiagnosticsNameTheAffectedArgument(): void
    {
        $query = MappedInput::forController(new ReflectionFunction(static function (
            #[MapQueryString(serializationContext: ['groups' => ['preview']])]
            Profile $filter,
        ): void {}), 'GET');
        self::assertIsString($query);
        self::assertStringContainsString("\$filter: Serializer context 'groups'", $query);

        $payload = MappedInput::forController(new ReflectionFunction(static function (
            #[MapRequestPayload(serializationContext: ['ignored_attributes' => ['note']])]
            Profile $body,
        ): void {}), 'POST');
        self::assertIsString($payload);
        self::assertStringContainsString("\$body: Serializer context 'ignored_attributes'", $payload);

        $invalid = MappedInput::forController(new ReflectionFunction(static function (
            #[MapRequestPayload]
            string $raw,
        ): void {}), 'POST');
        self::assertIsString($invalid);
        self::assertStringContainsString('$raw: Use a concrete input DTO', $invalid);

        $custom = MappedInput::forController(new ReflectionFunction(static function (
            #[MapRequestPayload(resolver: 'custom')]
            Profile $profile,
        ): void {}), 'POST');
        self::assertIsString($custom);
        self::assertStringStartsWith('$profile:', $custom);
        self::assertStringContainsString('Use the default Symfony resolver', $custom);
    }
}

final class Profile
{
    public function __construct(
        #[SerializedName('display')]
        #[Groups(['preview'])]
        public string $name,
        public ?string $note,
        #[Ignore]
        #[SerializedPath('[hidden][internal]')]
        public string $internal = 'server',
    ) {}
}

final class NestedProfile
{
    #[SerializedPath('[nested][name]')]
    public string $name;

    #[Context(denormalizationContext: ['groups' => ['preview']])]
    public Profile $profile;
}
