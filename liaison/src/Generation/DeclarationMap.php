<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use Symfony\Component\Filesystem\Path;

/** @internal Let "go to definition" open the PHP source of a generated type. */
final class DeclarationMap
{
    private const BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

    /** Mark a position in generated source with a PHP location such as src/Dto/Project.php:12. */
    public static function mark(?string $location): string
    {
        return $location === null ? '' : "\0$location\0";
    }

    public static function strip(string $source): string
    {
        return (string) preg_replace('~\0[^\0]*\0~', '', $source);
    }

    /**
     * Replace the marks with an inline source map.
     *
     * @param string $path Absolute path of the declaration file.
     */
    public static function embed(string $source, string $root, string $path): string
    {
        $sources = [];
        $lines = [];
        $previous = [0, 0];
        foreach (explode("\n", $source) as $line) {
            $segments = [];
            $column = $last = 0;
            foreach (preg_split('~\0([^\0]*)\0~', $line, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
                if (($index % 2) === 0) {
                    $column += strlen($part);
                    continue;
                }
                $colon = (int) strrpos($part, ':');
                $file = substr($part, 0, $colon);
                $position = [$sources[$file] ??= count($sources), (int) substr($part, $colon + 1) - 1];
                $segments[] =
                    self::number($column - $last)
                    . self::number($position[0] - $previous[0])
                    . self::number($position[1] - $previous[1])
                    . self::number(0);
                $last = $column;
                $previous = $position;
            }
            $lines[] = implode(',', $segments);
        }
        if (!$sources) {
            return $source;
        }
        $map = [
            'version' => 3,
            // TypeScript rejects a map without this name.
            'file' => basename($path),
            'sources' => array_map(static fn(string $file): string => Path::makeRelative(
                "$root/$file",
                dirname($path),
            ), array_keys($sources)),
            'names' => [],
            'mappings' => rtrim(implode(';', $lines), ';'),
        ];
        // TypeScript 6 ignores an inline map without this exact charset.
        $url = 'data:application/json;charset=utf-8;base64,';

        return (
            self::strip($source)
            . "//# sourceMappingURL=$url"
            . base64_encode(json_encode($map, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))
            . "\n"
        );
    }

    /** A base64 VLQ number, as source maps store them. */
    private static function number(int $value): string
    {
        $rest = $value < 0 ? (-$value << 1) | 1 : $value << 1;
        $encoded = '';
        do {
            $digit = $rest & 31;
            $rest >>= 5;
            $encoded .= self::BASE64[$rest ? $digit | 32 : $digit];
        } while ($rest);

        return $encoded;
    }
}
