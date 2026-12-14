<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Runtime;

use Kuleuven\Liaison\Runtime\ValidationErrors;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ValidationErrorsTest extends TestCase
{
    public function testUsesFirstTranslatedMessagePerPublicPathIncludingFormErrors(): void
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
                'members.0.email' => 'Required',
                '_form' => 'Invalid team',
            ],
            ValidationErrors::messages($failure, $names),
        );
        self::assertSame(
            [
                'filter.members.0.email' => 'Required',
                '_form' => 'Invalid team',
            ],
            ValidationErrors::messages($failure, $names, 'filter'),
        );
    }
}
