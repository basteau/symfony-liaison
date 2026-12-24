<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\PHPStan;

use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;

/** @internal Public PHPStan collector output, including cache hits and hard failures. */
final class ContractFormatter implements ErrorFormatter
{
    public function formatErrors(AnalysisResult $analysisResult, Output $output): int
    {
        $rows = ['renders' => [], 'shared' => [], 'providers' => []];
        foreach ($analysisResult->getCollectedData() as $data) {
            $key = match ($data->getCollectorType()) {
                RenderCollector::class => 'renders',
                SharedCollector::class => 'shared',
                SharedClassCollector::class => 'providers',
                default => null,
            };
            if ($key === null) {
                continue;
            }
            foreach ($data->getData() as $row) {
                $rows[$key][] = ['file' => $data->getFilePath()] + $row;
            }
        }
        $rows['errors'] = array_map(static fn($error): array => [
            'file' => $error->getFile(),
            'line' => $error->getLine(),
            'message' => $error->getMessage(),
        ], $analysisResult->getFileSpecificErrors());
        $rows['globalErrors'] = $analysisResult->getNotFileSpecificErrors();
        $rows['internalErrors'] = $analysisResult->hasInternalErrors();
        $rows['cacheUsed'] = $analysisResult->isResultCacheUsed();
        $output->writeRaw(json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n");

        return $analysisResult->hasErrors() || $analysisResult->hasInternalErrors() ? 1 : 0;
    }
}
