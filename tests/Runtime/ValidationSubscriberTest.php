<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Runtime;

use Basteau\Liaison\Runtime\LiaisonSubscriber;
use Basteau\Liaison\Runtime\PendingErrors;
use Basteau\Liaison\Runtime\ValidationSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\QueryParameterValueResolver;
use Symfony\Component\HttpKernel\Controller\ArgumentResolver\RequestPayloadValueResolver;
use Symfony\Component\HttpKernel\Controller\ControllerResolver;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernel;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\IsNull;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;

final class ValidationSubscriberTest extends TestCase
{
    public function testCustomQueryAndPayloadStatusesBecomeJsonValidationResponses(): void
    {
        $query = $this->handle(Request::create('/?filter[display]='), static function (
            #[MapQueryString(validationFailedStatusCode: 400, key: 'filter')]
            Submission $filter,
        ): void {});
        self::assertSame(422, $query->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"errors":{"filter.display":["Required","Too short"]}}',
            (string) $query->getContent(),
        );

        $request = Request::create(
            '/',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"display":""}',
        );
        $payload = $this->handle($request, static function (
            #[MapRequestPayload(validationFailedStatusCode: 409)]
            Submission $body,
        ): void {});
        self::assertSame(422, $payload->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"errors":{"display":["Required","Too short"]}}',
            (string) $payload->getContent(),
        );
    }

    public function testRootListViolationsRemainAnObjectEvenForContiguousRows(): void
    {
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '[{},{}]');
        $response = $this->handle($request, static function (
            #[MapRequestPayload(type: InvalidRow::class)]
            array $rows,
        ): void {});
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('{"errors":{"0":["Invalid"],"1":["Invalid"]}}', $response->getContent());
    }

    public function testCustomUploadFailureRedirectsWithTheWireName(): void
    {
        $request = Request::create('/', 'POST', files: ['photo' => new UploadedFile(
            __FILE__,
            'photo.txt',
            test: true,
        )]);
        $request->headers->set('X-Inertia', 'true');
        $request->headers->set('Referer', '/edit');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->setRequestFormat('html');
        $response = $this->handle($request, static function (
            #[MapUploadedFile(new IsNull(message: 'Rejected'), name: 'photo', validationFailedStatusCode: 400)]
            UploadedFile $file,
        ): void {});
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/edit', $response->headers->get('Location'));
        $request->setMethod('GET');
        self::assertSame(['photo' => 'Rejected'], PendingErrors::pull($request, '/edit', false));
    }

    public function testControllerValidationLookalikeIsNotMapped(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->handle(Request::create('/?display=Ada'), static function (#[MapQueryString] Submission $input): void {
            throw new NotFoundHttpException(
                previous: new ValidationFailedException($input, new ConstraintViolationList()),
            );
        });
    }

    public function testScalarConversionIsNotMapped(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->handle(Request::create('/?page=bad'), static function (#[MapQueryParameter] int $page): void {});
    }

    public function testMissingRequiredUploadUsesThePublicFieldName(): void
    {
        $response = $this->handle(Request::create('/', 'POST'), static function (
            #[MapUploadedFile(name: 'photo', validationFailedStatusCode: 404)]
            UploadedFile $file,
        ): void {});
        self::assertSame(422, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"errors":{"photo":["This value should not be null."]}}',
            (string) $response->getContent(),
        );
    }

    public function testInvalidCsrfIsNotMapped(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->handle(
            Request::create('/', 'POST'),
            static function (#[MapRequestPayload(validationFailedStatusCode: 403)] Submission $body): void {},
            false,
        );
    }

    private function handle(Request $request, callable $controller, bool $validToken = true): Response
    {
        $request->attributes->add(['_controller' => $controller, '_liaison' => true, '_format' => 'json']);
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $names = new MetadataAwareNameConverter($metadata);
        $serializer = new Serializer([
            new ArrayDenormalizer(),
            new ObjectNormalizer($metadata, $names),
        ], [new JsonEncoder()]);
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $resolver = new RequestPayloadValueResolver($serializer, $validator);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn($validToken);
        $router = $this->createStub(RouterInterface::class);
        $router->method('getContext')->willReturn(new RequestContext());
        $router->method('match')->willReturn(['_liaison' => true]);
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new LiaisonSubscriber($csrf, $serializer, 'submit', $validator, $csrf));
        $dispatcher->addSubscriber(new ValidationSubscriber($router, $names));
        $dispatcher->addSubscriber($resolver);
        $arguments = new ArgumentResolver(argumentValueResolvers: [$resolver, new QueryParameterValueResolver()]);

        return (new HttpKernel($dispatcher, new ControllerResolver(), argumentResolver: $arguments))->handle($request);
    }
}

final class InvalidRow
{
    #[Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        $context->addViolation('Invalid');
    }
}

final class Submission
{
    #[NotBlank(message: 'Required')]
    #[Length(min: 2, minMessage: 'Too short')]
    #[SerializedName('display')]
    public string $name;
}
