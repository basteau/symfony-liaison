<?php

declare(strict_types=1);

namespace Basteau\Liaison;

/** @internal Compares the small files of the installer. Memory grows with the product of both line counts. */
final class LineDiff
{
    /**
     * Every line of both texts in the unified format, without a header.
     *
     * @param list<string> $old
     * @param list<string> $new
     * @return list<string>
     */
    public static function of(array $old, array $new): array
    {
        $oldCount = count($old);
        $newCount = count($new);
        // The number of lines that the rest of both texts have in common, in order.
        $common = array_fill(0, $oldCount + 1, array_fill(0, $newCount + 1, 0));
        for ($i = $oldCount - 1; $i >= 0; --$i) {
            for ($j = $newCount - 1; $j >= 0; --$j) {
                $common[$i][$j] = $old[$i] === $new[$j]
                    ? $common[$i + 1][$j + 1] + 1
                    : max($common[$i + 1][$j], $common[$i][$j + 1]);
            }
        }

        $lines = [];
        $i = $j = 0;
        while ($i < $oldCount && $j < $newCount) {
            if ($old[$i] === $new[$j]) {
                $lines[] = ' ' . $old[$i];
                ++$i;
                ++$j;
            } elseif ($common[$i + 1][$j] >= $common[$i][$j + 1]) {
                $lines[] = '-' . $old[$i++];
            } else {
                $lines[] = '+' . $new[$j++];
            }
        }

        return [
            ...$lines,
            ...array_map(static fn(string $line): string => '-' . $line, array_slice($old, $i)),
            ...array_map(static fn(string $line): string => '+' . $line, array_slice($new, $j)),
        ];
    }
}
