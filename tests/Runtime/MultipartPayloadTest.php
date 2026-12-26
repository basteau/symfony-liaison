<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Runtime\LiaisonSubscriber;
use Basteau\Liaison\Runtime\MappedInput;
use Basteau\Liaison\Runtime\MultipartPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionFunction;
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
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MultipartPayloadTest extends TestCase
{
    public function testStandardMultipart(): void
    {
        $file = new UploadedFile(__FILE__, 'avatar.txt', test: true);
        [$body, $avatar, $docs] = $this->handle([
            'active' => '0',
            'count' => '0',
            'tags' => ['abc'],
            'child' => ['count' => '3'],
            '_payload' => 'ordinary',
        ], ['photo' => $file, 'docs' => [$file]]);
        self::assertFalse($body->active);
        self::assertSame(0, $body->count);
        self::assertSame(['abc'], $body->tags);
        self::assertSame(3, $body->child?->count);
        self::assertSame('ordinary', $body->title);
        self::assertSame($file, $avatar);
        self::assertSame([$file], $docs);
    }

    public function testStandardJsonWithoutFiles(): void
    {
        [$body, $avatar, $docs] =
            $this->handle('{"active":false,"count":0,"note":null,"tags":[],"photo":null,"docs":[]}', []);
        self::assertFalse($body->active);
        self::assertSame(0, $body->count);
        self::assertNull($body->note);
        self::assertSame([], $body->tags);
        self::assertNull($avatar);
        self::assertSame([], $docs);
    }

    public function testFormWithoutFilesReadsHtmlValuesLikeMultipart(): void
    {
        $html = ['active' => 'on', 'count' => '3', 'tags' => ['abc'], 'child' => ['count' => '4', 'active' => '0']];
        $file = new UploadedFile(__FILE__, 'avatar.txt', test: true);
        [$multipart] = $this->handle($html, ['photo' => $file]);
        [$json] = $this->handle(json_encode($html + ['photo' => null], JSON_THROW_ON_ERROR), []);
        self::assertTrue($json->active);
        self::assertSame(3, $json->count);
        self::assertSame(4, $json->child?->count);
        self::assertFalse($json->child->active);
        self::assertEquals($multipart, $json);
    }

    public function testJsonEndpointStaysStrict(): void
    {
        try {
            $this->handle('{"count":"3"}', [], format: 'json');
            self::fail('A JSON client must send a number.');
        } catch (HttpExceptionInterface $exception) {
            $failure = $exception->getPrevious();
            self::assertInstanceOf(ValidationFailedException::class, $failure);
            self::assertSame('count', $failure->getViolations()[0]->getPropertyPath());
        }
    }

    public function testOnlyFilesAndOptionalPlaceholders(): void
    {
        $file = new UploadedFile(__FILE__, 'avatar.txt', test: true);
        foreach ([[], ['photo' => '']] as $fields) {
            [$body, $avatar, $docs] = $this->handle($fields, ['docs' => [$file]]);
            self::assertSame(7, $body->count);
            self::assertNull($avatar);
            self::assertSame([$file], $docs);
        }
        $empty = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];
        [, $avatar] = $this->handle([], ['photo' => $empty, 'docs' => [$file]]);
        self::assertNull($avatar);
    }

    public static function invalidFields(): iterable
    {
        $file = new UploadedFile(__FILE__, 'avatar.txt', test: true);
        $valid = ['count' => '3'];
        yield 'unknown text' => [['unknown' => 'text'], ['photo' => $file]];
        yield 'unknown JSON' => ['{"unknown":1}', []];
        yield 'text instead of upload' => [['photo' => 'text'], []];
        yield 'text shadowed by upload' => [['photo' => 'text'], ['photo' => $file]];
        yield 'JSON instead of upload' => ['{"photo":"fake"}', []];
        yield 'JSON instead of list' => ['{"docs":["fake"]}', []];
        yield 'wrong alias' => [$valid, ['avatar' => $file]];
        yield 'single as list' => [$valid, ['photo' => [$file]]];
        yield 'list as single' => [$valid, ['docs' => $file]];
        yield 'nested files' => [$valid, ['docs' => [[$file]]]];
        yield 'keyed files' => [$valid, ['docs' => ['name' => $file]]];
    }

    #[DataProvider('invalidFields')]
    public function testBadFieldsAreNotValidationErrors(array|string $fields, array $files): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->handle($fields, $files);
    }

    public function testUrlEncodedFormDoesNotCountAsMultipart(): void
    {
        $this->expectException(UnsupportedMediaTypeHttpException::class);
        $this->handle(['count' => '3'], [], 'application/x-www-form-urlencoded');
    }

    public function testSerializerContextReachesTheJsonDecoder(): void
    {
        [$body] = $this->handle('{"note":123456789012345678901}', []);
        self::assertSame('123456789012345678901', $body->note);
    }

    public function testNativeValidationGroupsStatusAndJsonTypesArePreserved(): void
    {
        foreach ([
            ['note', '{"note":""}'],
            ['count', '{"count":"0","active":true}'],
            ['active', '{"active":"false","count":1}'],
            ['note', ['note' => '']],
            ['count', ['count' => 'oops']],
        ] as [$path, $fields]) {
            try {
                $this->handle(
                    $fields,
                    is_array($fields) ? ['photo' => new UploadedFile(__FILE__, 'a.txt', test: true)] : [],
                );
                self::fail('Expected a validation exception.');
            } catch (HttpExceptionInterface $exception) {
                self::assertSame(409, $exception->getStatusCode());
                $failure = $exception->getPrevious();
                self::assertInstanceOf(ValidationFailedException::class, $failure);
                self::assertSame($path, $failure->getViolations()[0]->getPropertyPath());
            }
        }
    }

    public function testExplicitFormatsMustPermitBothTransports(): void
    {
        $form = static function (
            #[MapRequestPayload(acceptFormat: 'form')]
            MultipartBody $body,
            #[MapUploadedFile]
            ?UploadedFile $file,
        ): void {};
        $json = static function (
            #[MapRequestPayload(acceptFormat: 'json')]
            MultipartBody $body,
            #[MapUploadedFile]
            ?UploadedFile $file,
        ): void {};
        self::assertSame("\$body: MapRequestPayload must accept 'json'.", MappedInput::forController(
            new ReflectionFunction($form),
            'POST',
        ));
        self::assertSame("\$body: MapRequestPayload must accept 'form'.", MappedInput::forController(
            new ReflectionFunction($json),
            'POST',
        ));
        $this->expectException(UnsupportedMediaTypeHttpException::class);
        $this->dispatch($this->filesOnly(), $json);
    }

    public function testFilesWithoutTextValidateAnEmptyDtoNotTheQueryString(): void
    {
        try {
            $this->dispatch($this->filesOnly(), static function (
                #[MapRequestPayload(validationGroups: ['required'], validationFailedStatusCode: 409)]
                MultipartBody $body,
                #[MapUploadedFile]
                UploadedFile $file,
            ): void {});
            self::fail('The query must not supply the missing title.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
            $failure = $exception->getPrevious();
            self::assertInstanceOf(ValidationFailedException::class, $failure);
            self::assertSame('title', $failure->getViolations()[0]->getPropertyPath());
        }
    }

    private function filesOnly(): Request
    {
        return Request::create(
            '/?_payload=from-query',
            'POST',
            files: ['file' => new UploadedFile(__FILE__, 'a.txt', test: true)],
            server: ['CONTENT_TYPE' => 'multipart/form-data; boundary=test'],
        );
    }

    public function testRequiredUploadIsValidatedOnItsWireName(): void
    {
        $request = Request::create(
            '/',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"photo":null}',
        );
        try {
            $this->dispatch($request, static function (
                #[MapUploadedFile(name: 'photo', validationFailedStatusCode: 409)]
                UploadedFile $avatar,
            ): void {});
            self::fail('Missing upload should fail validation.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
            $failure = $exception->getPrevious();
            self::assertInstanceOf(ValidationFailedException::class, $failure);
            self::assertSame('photo', $failure->getViolations()[0]->getPropertyPath());
            self::assertSame('Translated: This value should not be null.', $failure->getViolations()[0]->getMessage());
        }
    }

    /** @return array{MultipartBody, ?UploadedFile, array} */
    private function handle(
        array|string $fields,
        array $files,
        string $media = 'multipart/form-data; boundary=test',
        ?string $format = null,
    ): array {
        $request = is_string($fields)
            ? Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $fields)
            : Request::create('/?count=123', 'POST', $fields, files: $files, server: ['CONTENT_TYPE' => $media]);
        $request->setRequestFormat($format);
        $result = [];
        $controller = static function (
            #[MapRequestPayload(
                acceptFormat: ['form', 'json'],
                serializationContext: [
                    'json_decode_options' => JSON_BIGINT_AS_STRING,
                    'allow_extra_attributes' => false,
                ],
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
        $originalFiles = $request->files->all();
        $this->dispatch($request, $controller);
        self::assertSame(is_array($fields) ? $fields : [], $request->request->all());
        self::assertSame($originalFiles, $request->files->all());
        self::assertNotEmpty($result);

        return $result;
    }

    private function dispatch(Request $request, callable $controller): void
    {
        $request->attributes->add(['_controller' => $controller, '_liaison' => true]);
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer([
            new MultipartPayload(),
            new ObjectNormalizer(
                $metadata,
                new MetadataAwareNameConverter($metadata),
                propertyTypeExtractor: new ReflectionExtractor(),
            ),
        ], [new JsonEncoder()]);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $message): string => "Translated: $message");
        $validator = Validation::createValidatorBuilder()
            ->setTranslator($translator)
            ->enableAttributeMapping()
            ->getValidator();
        $resolver = new RequestPayloadValueResolver($serializer, $validator);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new LiaisonSubscriber($csrf, $serializer, 'submit', $validator, $csrf));
        // The marked argument must not affect a separate denormalization of the same DTO.
        $dispatcher->addListener(KernelEvents::CONTROLLER_ARGUMENTS, static function () use ($serializer): void {
            $other = $serializer->denormalize(['count' => '99'], MultipartBody::class, 'csv');
            self::assertSame(99, $other->count);
        });
        $dispatcher->addSubscriber($resolver);
        $arguments = new ArgumentResolver(argumentValueResolvers: [$resolver]);
        (new HttpKernel($dispatcher, new ControllerResolver(), argumentResolver: $arguments))->handle($request);
    }
}

final class MultipartBody
{
    #[SerializedName('_payload')]
    #[NotBlank(groups: ['required'])]
    public string $title = '';
    public bool $active = true;
    public int $count = 7;
    #[NotBlank(allowNull: true, groups: ['submit'])]
    public ?string $note = 'default';
    public array $tags = ['initial'];
    public ?self $child = null;
}
