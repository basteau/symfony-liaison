<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Serializer\Exception\UnexpectedPropertyException;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/** @internal Keep Symfony's argument validation, but map uploads separately from DTO fields. */
final class MultipartPayload implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    public static function mapping(
        Request $request,
        MappedInput $input,
        MapRequestPayload $map,
    ): MapRequestPayload|MapQueryString {
        $media = explode(';', (string) $request->headers->get('Content-Type'), limit: 2)[0];
        $multipart = strtolower(trim($media)) === 'multipart/form-data';
        if (!$multipart && ($request->getContentTypeFormat() !== 'json' || $request->files->count())) {
            throw new UnsupportedMediaTypeHttpException('Expected JSON or multipart/form-data.');
        }

        // Symfony may merge files into the data before denormalization. Keep the original
        // text fields on this invocation's marker, never on the cached attribute or request.
        $fields = $multipart ? $request->request->all() : null;
        $options = [
            'serializationContext' =>
                [self::class => ['input' => $input, 'fields' => $fields]] + $map->serializationContext,
            'validationGroups' => $map->validationGroups,
            'validationFailedStatusCode' => $map->validationFailedStatusCode,
        ];
        // A files-only multipart body has no text bag. Symfony 7.4 rejects it before
        // denormalization, so use its array mapper; the marker below ignores query data.
        $supportsEmpty = property_exists($map, 'mapWhenEmpty');
        if ($supportsEmpty) {
            $options['mapWhenEmpty'] = $fields === [] || $map->mapWhenEmpty;
        }
        $copy = $fields === [] && !$supportsEmpty
            ? new MapQueryString(...$options)
            : new MapRequestPayload(...$options, acceptFormat: $map->acceptFormat, type: $map->type);
        $copy->metadata = $map->metadata;

        return $copy;
    }

    public static function checkFiles(Request $request, MappedInput $input): void
    {
        foreach ($request->files->all() as $name => $file) {
            $parameter = $input->files[$name] ?? null;
            if ($parameter === null) {
                throw new BadRequestHttpException('Unknown upload field.');
            }
            // FileBag converts PHP's UPLOAD_ERR_NO_FILE to null.
            if ($file === null) {
                continue;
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
        return ($context[self::class]['input']->dto ?? null) === $type;
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        /** @var array{input: MappedInput, fields: ?array} $marker */
        $marker = $context[self::class];
        unset($context[self::class]);
        $data = $marker['fields'] ?? $data;
        if (!is_array($data) || $data !== [] && array_is_list($data)) {
            throw new BadRequestHttpException('Expected an object payload.');
        }
        $files = $marker['input']->files;
        // Inertia sends an unselected file as null in JSON and an empty string in FormData.
        $unselected = $marker['fields'] === null ? null : '';
        foreach (array_intersect_key($data, $files) as $name => $value) {
            $empty = MappingAttribute::multiple($files[$name]) ? [] : $unselected;
            if ($value !== $empty) {
                throw new BadRequestHttpException('Unexpected text in an upload field.');
            }
            unset($data[$name]);
        }
        try {
            return $this->denormalizer->denormalize($data, $type, $format, $context);
        } catch (ExtraAttributesException|UnexpectedPropertyException $exception) {
            throw new BadRequestHttpException('Unexpected payload field.', $exception);
        }
    }
}
