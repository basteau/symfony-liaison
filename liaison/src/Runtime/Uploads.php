<?php

declare(strict_types=1);

namespace Basteau\Liaison\Runtime;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** @internal Check uploads against the declared arguments before Symfony maps them. */
final class Uploads
{
    public static function check(Request $request, MappedInput $input): void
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

    public static function requireFile(
        Request $request,
        MappedInput $input,
        MapUploadedFile $argument,
        ValidatorInterface $validator,
    ): void {
        $name = $argument->name ?? $argument->metadata->getName();
        $parameter = $input->files[$name];
        if (
            $request->files->get($name) !== null
            || MappingAttribute::optional($parameter)
            || MappingAttribute::multiple($parameter)
        ) {
            return;
        }
        // Symfony skips validation for null and otherwise throws a bare HTTP exception.
        $context = $validator->startContext()->atPath($name);
        if ($argument->constraints) {
            $context->validate(null, $argument->constraints);
        }
        if (!count($context->getViolations())) {
            $context->validate(null, new NotNull());
        }
        $violations = $context->getViolations();
        throw HttpException::fromStatusCode(
            $argument->validationFailedStatusCode,
            (string) $violations[0]->getMessage(),
            new ValidationFailedException(null, $violations),
        );
    }
}
