<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** @internal Run isolated, cached PHPStan analysis without invoking the application. */
final class PageInference
{
    /**
     * @param list<string> $directories
     * @return array{renders: list<PageContractRow>, shared: list<PageContractRow>, providers: list<PageContractRow>, cacheUsed: bool}
     */
    public function collect(string $root, array $directories): array
    {
        $root = Path::canonicalize($root);
        $binary = "$root/vendor/bin/phpstan";
        if (!is_file($binary)) {
            throw new LogicException(
                'Page inference needs PHPStan. Run composer require --dev phpstan/phpstan:^2.4.1.',
            );
        }
        $paths = $this->paths($root, $directories);
        $extension = Path::canonicalize(__DIR__ . '/../../phpstan');
        $cache = "$root/var/cache/liaison/phpstan/" . substr(hash('sha256', implode("\n", $paths)), 0, 16);
        $configuration = "$cache/contracts.neon";
        $config = $this->configuration($paths, $cache, $extension);
        $filesystem = new Filesystem();
        $filesystem->mkdir($cache);
        if (!is_file($configuration) || file_get_contents($configuration) !== $config) {
            $filesystem->dumpFile($configuration, $config);
        }
        $process = new Process(
            [
                PHP_BINARY,
                // This short-lived analysis has no workers to share optimized bytecode with.
                // File-only mode keeps PHPStan from enabling shared OPcache on restart.
                '-d',
                'opcache.enable_cli=0',
                '-d',
                'opcache.file_cache_only=1',
                $binary,
                'analyse',
                '--configuration=' . $configuration,
                '--autoload-file=' . "$extension/bootstrap.php",
                '--error-format=liaison',
                '--no-progress',
                '--no-ansi',
                // PHPStan's own advice to raise php.ini cannot reach this child process.
                '--memory-limit=-1',
            ],
            $root,
        );
        $process->setTimeout(120);
        try {
            $process->run();
        } catch (ExceptionInterface $error) {
            throw new LogicException('PHPStan page inference failed: ' . $error->getMessage(), previous: $error);
        }
        return (new PageAnalysisResult())->decode($process, $root);
    }

    /**
     * @param list<string> $directories
     * @return list<string>
     */
    private function paths(string $root, array $directories): array
    {
        $paths = [];
        foreach ($directories ?: ['src'] as $directory) {
            $path = Path::canonicalize("$root/$directory");
            if (Path::isAbsolute($directory) || !Path::isBasePath($root, $path) || !is_dir($path)) {
                throw new LogicException(
                    "Invalid page inference directory '$directory': expected a project-relative PHP directory.",
                );
            }
            $paths[] = $path;
        }
        sort($paths);
        return $paths;
    }

    /** @param list<string> $paths */
    private function configuration(array $paths, string $cache, string $extension): string
    {
        $revision = '';
        foreach (glob("$extension/*.php") ?: [] as $file) {
            $revision .= hash_file('sha256', $file);
        }
        $revision = substr(hash('sha256', $revision), 0, 16);
        $quote = static fn(string $value): string => json_encode(
            str_replace('%', '%%', $value),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
        // Collect types without running rules: the app's own PHPStan setup judges the rest of its code.
        $config = "parameters:\n    customRulesetUsed: true\n    reportUnmatchedIgnoredErrors: false\n    parallel:\n        maximumNumberOfProcesses: 1\n    paths:\n";
        foreach ($paths as $path) {
            $config .= '        - ' . $quote($path) . "\n";
        }
        $config .= '    tmpDir: ' . $quote("$cache/results-$revision") . "\n";
        $config .= "    scanDirectories:\n        - " . $quote(Path::canonicalize(__DIR__ . '/..')) . "\n";
        return $config . <<<'NEON'
            services:
                -
                    class: Basteau\Liaison\PHPStan\RenderCollector
                    tags: [phpstan.collector]
                -
                    class: Basteau\Liaison\PHPStan\SharedCollector
                    tags: [phpstan.collector]
                -
                    class: Basteau\Liaison\PHPStan\SharedClassCollector
                    tags: [phpstan.collector]
                -
                    class: Basteau\Liaison\PHPStan\PropReturnType
                    tags: [phpstan.broker.dynamicMethodReturnTypeExtension]
                errorFormatter.liaison:
                    class: Basteau\Liaison\PHPStan\ContractFormatter

            NEON;
    }
}
