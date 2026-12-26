<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use JsonException;
use LogicException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Process;

/** @internal Validate the PHPStan subprocess envelope and reject failed or incomplete analyses. */
final class PageAnalysisResult
{
    /** @return array{renders: list<PageContractRow>, flash: list<PageContractRow>, shared: list<PageContractRow>, providers: list<PageContractRow>} */
    public function decode(Process $process, string $root): array
    {
        try {
            $result = json_decode($process->getOutput(), associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new LogicException(
                'PHPStan page inference did not return contracts: '
                    . trim($process->getErrorOutput() ?: $process->getOutput()),
                previous: $error,
            );
        }
        if (!is_array($result) || !is_bool($result['internalErrors'] ?? null)) {
            throw new LogicException('PHPStan returned an invalid contract envelope.');
        }
        $errors = $this->errors($result, $root);
        if (!$process->isSuccessful() || $errors || $result['internalErrors']) {
            throw new LogicException(
                "PHPStan page inference failed:\n- "
                    . implode("\n- ", $errors ?: ['An internal analysis error occurred.']),
            );
        }
        return [
            'renders' => $this->rows($result['renders'] ?? null),
            'flash' => $this->rows($result['flash'] ?? null),
            'shared' => $this->rows($result['shared'] ?? null),
            'providers' => $this->rows($result['providers'] ?? null),
        ];
    }

    /** @return list<PageContractRow> */
    private function rows(mixed $rows): array
    {
        if (!is_array($rows)) {
            throw new LogicException('PHPStan returned invalid contract rows.');
        }
        $rows = array_map(PageContractRow::from(...), $rows);
        // PHPStan's parallel workers finish in any order, and the first row decides what "go to definition" opens.
        usort(
            $rows,
            static fn(PageContractRow $a, PageContractRow $b): int => [$a->file, $a->line] <=> [$b->file, $b->line],
        );
        return $rows;
    }

    /** @return list<string> */
    private function errors(array $result, string $root): array
    {
        if (!is_array($result['errors'] ?? null) || !is_array($result['globalErrors'] ?? null)) {
            throw new LogicException('PHPStan returned invalid diagnostics.');
        }
        $errors = [];
        foreach ([...$result['globalErrors'], ...$result['errors']] as $error) {
            if (is_string($error)) {
                $errors[] = $error;
                continue;
            }
            if (
                !is_array($error)
                || !is_string($error['file'] ?? null)
                || !is_int($error['line'] ?? null)
                || !is_string($error['message'] ?? null)
            ) {
                throw new LogicException('PHPStan returned an invalid diagnostic.');
            }
            $errors[] = Path::makeRelative($error['file'], $root) . ':' . $error['line'] . ': ' . $error['message'];
        }
        return $errors;
    }
}
