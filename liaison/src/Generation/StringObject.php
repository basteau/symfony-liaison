<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use DateInterval;
use DateTimeInterface;
use DateTimeZone;

/** @internal The classes that Symfony's serializer reads and writes as one string. */
final class StringObject
{
    private const CLASSES = [
        DateTimeInterface::class,
        DateTimeZone::class,
        DateInterval::class,
        'Symfony\Component\Uid\AbstractUid',
    ];

    public static function is(string $class): bool
    {
        foreach (self::CLASSES as $string) {
            if (is_a($class, $string, true)) {
                return true;
            }
        }

        return false;
    }
}
