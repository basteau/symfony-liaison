<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Runtime\LiaisonSubscriber;
use Basteau\Liaison\Runtime\MultipartPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\RequestPayloadValueResolver;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;

final class MultipartPayloadTest extends TestCase
{
    public function testOnlyTheMappedArgumentUsesTheEnvelopeWithAndWithoutAnUpload(): void
    {
        $file = new UploadedFile(__FILE__, 'avatar.txt', test: true);
        $json = '{"active":false,"count":0,"note":null,"tags":[],"child":{"count":3}}';
        foreach ([['photo' => $file, 'docs' => [$file]], []] as $files) {
            [$body, $avatar, $docs] = $this->handle(['_payload' => $json], $files);
            self::assertFalse($body->active);
            self::assertSame(0, $body->count);
            self::assertNull($body->note);
            self::assertSame([], $body->tags);
            self::assertNotNull($body->child);
            self::assertSame(3, $body->child->count);
            self::assertSame('default', $body->child->note);
            self::assertSame($files['photo'] ?? null, $avatar);
            self::assertSame($files['docs'] ?? [], $docs);
        }
    }

    public static function invalidEnvelopes(): iterable
    {
        $file = new UploadedFile(__FILE__, 'avatar.txt', test: true);
        $valid = ['_payload' => '{}'];
        yield 'missing' => [[], []];
        yield 'nested field' => [['_payload' => ['{}']], []];
        yield 'broken json' => [['_payload' => '{'], []];
        yield 'list' => [['_payload' => '[]'], []];
        yield 'scalar' => [['_payload' => 'null'], []];
        yield 'extra text' => [$valid + ['photo' => 'text'], []];
        yield 'wrong alias' => [$valid, ['avatar' => $file]];
        yield 'single as list' => [$valid, ['photo' => [$file]]];
        yield 'list as single' => [$valid, ['docs' => $file]];
        yield 'nested files' => [$valid, ['docs' => [[$file]]]];
        yield 'keyed files' => [$valid, ['docs' => ['name' => $file]]];
    }

    #[DataProvider('invalidEnvelopes')]
    public function testBadEnvelopesAreNotValidationErrors(array $fields, array $files): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->handle($fields, $files);
    }

    public function testUrlEncodedFormDoesNotCountAsMultipart(): void
    {
        $this->expectException(UnsupportedMediaTypeHttpException::class);
        $this->handle(['_payload' => '{}'], [], 'application/x-www-form-urlencoded');
    }

    public function testSerializerContextReachesTheJsonDecoder(): void
    {
        [$body] = $this->handle(['_payload' => '{"note":123456789012345678901}'], []);
        self::assertSame('123456789012345678901', $body->note);
    }

    public function testNativeValidationGroupsStatusAndJsonTypesArePreserved(): void
    {
        foreach ([
            'note' => '{"note":""}',
            'count' => '{"count":"0"}',
            'active' => '{"active":"false"}',
        ] as $path => $json) {
            try {
                $this->handle(['_payload' => $json], []);
                self::fail('Expected a validation exception.');
            } catch (HttpExceptionInterface $exception) {
                self::assertSame(409, $exception->getStatusCode());
                $failure = $exception->getPrevious();
                self::assertInstanceOf(ValidationFailedException::class, $failure);
                self::assertSame($path, $failure->getViolations()[0]->getPropertyPath());
            }
        }
    }

    /** @return array{MultipartBody, ?UploadedFile, array} */
    private function handle(array $fields, array $files, string $media = 'multipart/form-data; boundary=test'): array
    {
        $request = Request::create('/', 'POST', $fields, files: $files, server: ['CONTENT_TYPE' => $media]);
        $result = [];
        $controller = static function (
            #[MapRequestPayload(
                acceptFormat: 'form',
                serializationContext: ['json_decode_options' => JSON_BIGINT_AS_STRING],
                validationGroups: ['submit'],
                validationFailedStatusCode: 409,
            )]
            MultipartBody $body,
            #[MapUploadedFile(name: 'photo')]
            ?UploadedFile $avatar,
            #[MapUploadedFile]
            array $docs,
        ) use (&$result): Response {
            $result = [$body, $avatar, $docs];
            return new Response();
        };
        $request->attributes->add(['_controller' => $controller, '_liaison' => true]);
        $serializer = new Serializer([
            new MultipartPayload(),
            new ObjectNormalizer(propertyTypeExtractor: new ReflectionExtractor()),
        ], [new JsonEncoder()]);
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $resolver = new RequestPayloadValueResolver($serializer, $validator);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new LiaisonSubscriber($csrf, $serializer, 'submit'));
        // Between marking and resolving, even identical form data and the same DTO must use normal CSV rules.
        $dispatcher->addListener(KernelEvents::CONTROLLER_ARGUMENTS, static function () use (
            $serializer,
            $fields,
        ): void {
            $other = $serializer->denormalize($fields, MultipartBody::class, 'csv');
            self::assertSame(7, $other->count);
        });
        $dispatcher->addSubscriber($resolver);
        $arguments = new ArgumentResolver(argumentValueResolvers: [$resolver]);
        (new HttpKernel($dispatcher, new ControllerResolver(), argumentResolver: $arguments))->handle($request);
        self::assertNotEmpty($result);

        return $result;
    }
}

final class MultipartBody
{
    public bool $active = true;
    public int $count = 7;
    #[NotBlank(allowNull: true, groups: ['submit'])]
    public ?string $note = 'default';
    public array $tags = ['initial'];
    public ?self $child = null;
}
