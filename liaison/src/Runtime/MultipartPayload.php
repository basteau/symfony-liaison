<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Serializer\Exception\UnexpectedPropertyException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\SerializerAwareInterface;
use Symfony\Component\Serializer\SerializerInterface;

/** @internal Keep Symfony's argument validation, but deserialize only the JSON part as the DTO. */
final class MultipartPayload implements DenormalizerInterface, SerializerAwareInterface
{
    private SerializerInterface $serializer;

    public function setSerializer(SerializerInterface $serializer): void
    {
        $this->serializer = $serializer;
    }

    public static function mapping(Request $request, MappedInput $input, MapRequestPayload $map): MapRequestPayload
    {
        $media = explode(';', (string) $request->headers->get('Content-Type'), limit: 2)[0];
        if (strtolower(trim($media)) !== 'multipart/form-data') {
            throw new UnsupportedMediaTypeHttpException('Expected multipart/form-data.');
        }

        $fields = $request->request->all();
        $json = $fields['_payload'] ?? null;
        if (count($fields) !== 1 || !is_string($json) || !str_starts_with(ltrim($json), '{') || !json_validate($json)) {
            throw new BadRequestHttpException('Expected a single _payload field containing a JSON object.');
        }
        self::checkFiles($request, $input);

        // The resolver's marker can be cached. Scope the context to this invocation only.
        $copy = new MapRequestPayload(
            acceptFormat: $map->acceptFormat,
            serializationContext: [self::class => $map] + $map->serializationContext,
            validationGroups: $map->validationGroups,
            validationFailedStatusCode: $map->validationFailedStatusCode,
            type: $map->type,
        );
        if (property_exists($map, 'mapWhenEmpty')) {
            $copy->mapWhenEmpty = $map->mapWhenEmpty;
        }
        $copy->metadata = $map->metadata;

        return $copy;
    }

    private static function checkFiles(Request $request, MappedInput $input): void
    {
        foreach ($request->files->all() as $name => $file) {
            $parameter = $input->files[$name] ?? null;
            if ($parameter === null) {
                throw new BadRequestHttpException('Unknown upload field.');
            }
            $many = MappingAttribute::multiple($parameter);
            if ($many ? !is_array($file) || !array_is_list($file) : !$file instanceof UploadedFile) {
                throw new BadRequestHttpException('Unexpected upload shape.');
            }
            if (is_array($file) && !array_all($file, static fn($item): bool => $item instanceof UploadedFile)) {
                throw new BadRequestHttpException('Expected a flat list of uploads.');
            }
        }
    }

    public function getSupportedTypes(?string $format): array
    {
        return ['object' => false];
    }

    public function supportsDenormalization(
        mixed $data,
        string $type,
        ?string $format = null,
        array $context = [],
    ): bool {
        return ($context[self::class] ?? null) instanceof MapRequestPayload;
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        /** @var array{_payload: string} $data */
        /** @var MapRequestPayload $map */
        $map = $context[self::class];
        // Drop the resolver's form-only boolean coercion, not an explicit serializer option.
        if (!array_key_exists('filter_bool', $map->serializationContext)) {
            unset($context['filter_bool']);
        }
        unset($context[self::class]);
        try {
            return $this->serializer->deserialize($data['_payload'], $type, 'json', $context);
        } catch (NotEncodableValueException|UnexpectedPropertyException $exception) {
            throw new BadRequestHttpException('Invalid JSON payload.', $exception);
        }
    }
}
