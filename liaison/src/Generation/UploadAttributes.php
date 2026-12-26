<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Basteau\Liaison\Runtime\MappingAttribute;
use ReflectionParameter;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Validator\Constraints\File;

/** @internal HTML attributes of a file input, from an upload argument and its File or Image constraint. */
final class UploadAttributes
{
    /** @return array<string, bool|string> */
    public static function of(ReflectionParameter $parameter): array
    {
        $attributes = ['type' => 'file'];
        if (MappingAttribute::multiple($parameter)) {
            $attributes['multiple'] = true;
        } elseif (!MappingAttribute::optional($parameter)) {
            $attributes['required'] = true;
        }
        $constraints = $parameter->getAttributes(MapUploadedFile::class)[0]->newInstance()->constraints;
        foreach (is_array($constraints) ? $constraints : [$constraints] as $constraint) {
            $accept = $constraint instanceof File ? self::accept($constraint) : [];
            if ($accept) {
                $attributes['accept'] = implode(',', $accept);
            }
        }

        return $attributes;
    }

    /** @return list<string> */
    private static function accept(File $file): array
    {
        $accept = array_values(array_filter((array) $file->mimeTypes, is_string(...)));
        if ($accept) {
            return $accept;
        }
        foreach ((array) $file->extensions as $key => $value) {
            // An extension can also be the key of its own media types.
            $extension = is_string($key) ? $key : $value;
            if (is_string($extension)) {
                $accept[] = ".$extension";
            }
        }

        return $accept;
    }
}
