<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests\Generation;

use Kuleuven\Liaison\Generation\GeneratedFiles;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class GeneratedFilesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/liaison-generated-' . bin2hex(random_bytes(5));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testReplacesItsOwnFilesWithoutTouchingUnchangedOnesOrTranslations(): void
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile("$this->directory/App/stale.ts", 'from a build without a manifest');
        $filesystem->dumpFile("$this->directory/App/first.ts", 'first');
        $filesystem->dumpFile("$this->directory/translations/index.ts", 'catalog');
        touch("$this->directory/App/first.ts", 1_234_567_890);

        GeneratedFiles::write($this->directory, ['App/first.ts' => 'first', 'App/second.ts' => 'second']);

        clearstatcache();
        self::assertFileDoesNotExist("$this->directory/App/stale.ts");
        self::assertSame(1_234_567_890, filemtime("$this->directory/App/first.ts"));
        self::assertStringEqualsFile("$this->directory/App/second.ts", 'second');
        self::assertStringEqualsFile("$this->directory/translations/index.ts", 'catalog');
    }

    public function testCaseOnlyRenameKeepsTheReplacement(): void
    {
        GeneratedFiles::write($this->directory, ['App/Show.ts' => 'previous']);
        GeneratedFiles::write($this->directory, ['App/show.ts' => 'current']);

        self::assertStringEqualsFile("$this->directory/App/show.ts", 'current');
        self::assertCount(1, glob("$this->directory/App/*") ?: []);
    }
}
