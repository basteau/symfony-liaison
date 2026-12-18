<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation;

use Kuleuven\Liaison\Generation\GeneratedFiles;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class GeneratedFilesTest extends TestCase
{
    public function testCollisionStopsBeforeChangingAnyFiles(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-collision-' . bin2hex(random_bytes(5));
        $writer = new GeneratedFiles();
        try {
            $writer->write($directory, ['first.ts' => 'original']);
            file_put_contents("$directory/host.ts", 'host');
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('Refusing to overwrite');
            $writer->write($directory, ['first.ts' => 'changed', 'host.ts' => 'generated']);
        } finally {
            self::assertSame('original', file_get_contents("$directory/first.ts"));
            self::assertSame('host', file_get_contents("$directory/host.ts"));
            (new Filesystem())->remove($directory);
        }
    }

    public function testFailedWriteKeepsPreviousManifestAndNeverPrunesDirectories(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-failure-' . bin2hex(random_bytes(5));
        $filesystem = new Filesystem();
        try {
            $writer = new GeneratedFiles();
            $writer->write($directory, ['old.ts' => 'old']);
            $manifest = $filesystem->readFile("$directory/.liaison-manifest.json");
            $broken = $this->createStub(Filesystem::class);
            $broken
                ->method('dumpFile')
                ->willReturnCallback(static function (string $file, string $source) use ($filesystem): void {
                    if (basename($file) === 'second.ts') {
                        throw new \RuntimeException('disk full');
                    }
                    $filesystem->dumpFile($file, $source);
                });
            $files = ['new.ts' => 'new', 'second.ts' => 'second'];
            try {
                (new GeneratedFiles($broken))->write($directory, $files);
                self::fail('Expected write failure.');
            } catch (\RuntimeException $error) {
                self::assertSame('disk full', $error->getMessage());
                self::assertFileExists("$directory/old.ts");
                self::assertFileDoesNotExist("$directory/new.ts");
                self::assertSame($manifest, $filesystem->readFile("$directory/.liaison-manifest.json"));
            }
            $writer->write($directory, $files + ['old.ts' => 'old']);
            self::assertSame('second', $filesystem->readFile("$directory/second.ts"));
            $filesystem->remove("$directory/old.ts");
            $filesystem->dumpFile("$directory/old.ts/host", 'host');
            try {
                $writer->write($directory, []);
                self::fail('Expected directory refusal.');
            } catch (LogicException) {
                self::assertFileExists("$directory/old.ts/host");
            }
        } finally {
            $filesystem->remove($directory);
        }
    }

    public function testCaseOnlyRenameDoesNotPruneTheReplacement(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-rename-' . bin2hex(random_bytes(5));
        $writer = new GeneratedFiles();
        try {
            $writer->write($directory, ['App/Show.ts' => 'previous']);
            $writer->write($directory, ['App/show.ts' => 'current']);
            self::assertSame('current', file_get_contents("$directory/App/show.ts"));
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    public function testOwnershipNoopPruningAndSymlinkRefusal(): void
    {
        $directory = realpath(sys_get_temp_dir()) . '/liaison-owned-' . bin2hex(random_bytes(5));
        $filesystem = new Filesystem();
        $writer = new GeneratedFiles();
        try {
            $writer->write($directory, ['App/first.ts' => 'first', 'App/stale.ts' => 'stale']);
            file_put_contents($directory . '/host.ts', 'owned by host');
            touch($directory . '/App/first.ts', 1234567890);
            $writer->write($directory, ['App/first.ts' => 'first']);
            clearstatcache();
            self::assertSame(1234567890, filemtime($directory . '/App/first.ts'));
            self::assertFileDoesNotExist($directory . '/App/stale.ts');
            self::assertFileExists($directory . '/host.ts');
            $manifest = file_get_contents($directory . '/.liaison-manifest.json');
            symlink($directory . '/host.ts', $directory . '/App/link.ts');
            try {
                $writer->write($directory, ['App/link.ts' => 'overwrite']);
                self::fail('Symlinks must be refused.');
            } catch (LogicException) {
                self::assertSame('owned by host', file_get_contents($directory . '/host.ts'));
                self::assertSame($manifest, file_get_contents($directory . '/.liaison-manifest.json'));
                self::assertFileExists($directory . '/App/first.ts');
            }
        } finally {
            $filesystem->remove($directory);
        }
    }
}
