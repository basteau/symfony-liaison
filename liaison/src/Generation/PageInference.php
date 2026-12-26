<?php

declare(strict_types=1);

namespace Basteau\Liaison\Generation;

use LogicException;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** @internal Run PHPStan on the files that decide page props, without invoking the application. */
final class PageInference
{
    /**
     * A file without any of these cannot contribute props or flash messages. Skip calls that are
     * certainly Twig's: a template literal, or $this->render(), because Liaison is final.
     */
    private const RELEVANT = '/(?<!\$this)->\s*render\s*\((?!\s*["\'][^"\']*\.twig["\'])|\bSharedProps\b|\badd(?:Flash)?\s*\(\s*["\']liaison["\']/';

    /**
     * @param list<string> $directories
     * @param ?list<string> $providers Registered SharedProps classes, which can inherit share() from anywhere.
     * @return array{renders: list<PageContractRow>, flash: list<PageContractRow>, shared: list<PageContractRow>, providers: list<PageContractRow>}
     */
    public function collect(string $root, array $directories, ?array $providers = null): array
    {
        $root = Path::canonicalize($root);
        $binary = "$root/vendor/bin/phpstan";
        if (!is_file($binary)) {
            throw new LogicException(
                'Page inference needs PHPStan. Run composer require --dev phpstan/phpstan:^2.4.1.',
            );
        }
        $files = $this->files($this->paths($root, $directories), $providers ?? []);
        if (!$files) {
            return ['renders' => [], 'flash' => [], 'shared' => [], 'providers' => []];
        }
        $extension = Path::canonicalize(__DIR__ . '/../../phpstan');
        $process = new Process(
            [
                PHP_BINARY,
                // This short-lived analysis gains nothing from shared OPcache.
                // File-only mode keeps PHPStan from enabling it on restart.
                '-d',
                'opcache.enable_cli=0',
                '-d',
                'opcache.file_cache_only=1',
                $binary,
                'analyse',
                "--configuration=$extension/contracts.neon",
                "--autoload-file=$extension/bootstrap.php",
                '--error-format=liaison',
                '--no-progress',
                '--no-ansi',
                // PHPStan's own advice to raise php.ini cannot reach this child process.
                '--memory-limit=-1',
                // Naming files also turns off PHPStan's result cache, so an edit elsewhere cannot leave stale props.
                ...array_map(static fn(string $file): string => Path::makeRelative($file, $root), $files),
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
     * @param list<string> $paths
     * @param list<string> $providers
     * @return list<string>
     */
    private function files(array $paths, array $providers): array
    {
        $files = [];
        foreach ($providers as $provider) {
            if (class_exists($provider)) {
                $share = new ReflectionMethod($provider, 'share');
                $files[(string) (new ReflectionClass($provider))->getFileName()] = true;
                // These differ when the declaring class takes share() from a trait.
                $files[(string) $share->getDeclaringClass()->getFileName()] = true;
                $files[(string) $share->getFileName()] = true;
            }
        }
        $pattern = self::RELEVANT;
        do {
            $traits = [];
            $matches = (new Finder())
                ->files()
                ->followLinks()
                ->in($paths)
                ->name('*.php')
                ->contains($pattern);
            foreach ($matches as $file) {
                $path = Path::canonicalize($file->getPathname());
                if (!isset($files[$path])) {
                    $files[$path] = true;
                    preg_match_all('~^[^*/#]*\btrait\s+(\w+)~m', $file->getContents(), $declared);
                    array_push($traits, ...$declared[1]);
                }
            }
            // PHPStan analyses a trait through the classes that use it, which need not call render() themselves.
            $pattern = '/\b(?:' . implode('|', $traits) . ')\b/';
        } while ($traits);
        $files = array_keys($files);
        sort($files);

        return $files;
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
        return $paths;
    }
}
