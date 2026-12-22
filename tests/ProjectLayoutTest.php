<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests;

use InvalidArgumentException;
use Kuleuven\Liaison\ProjectLayout;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProjectLayoutTest extends TestCase
{
    public function testDefaultsFollowTheFrontendWithoutScanningHostDtos(): void
    {
        $layout = new ProjectLayout('ui/Customer Portal');
        self::assertSame('ui/Customer Portal/generated', $layout->generated);
        self::assertSame(['ui/Customer Portal/pages'], $layout->pages);
        self::assertSame([], $layout->dtos);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsafeFolders(): iterable
    {
        yield 'absolute' => ['/outside', "Invalid folder '/outside'"];
        yield 'traversal' => ['app/../other', "Invalid folder 'app/../other'"];
        yield 'trailing slash' => ['modules/', "Invalid folder 'modules/'"];
        yield 'recursive glob' => ['modules/**/Pages', 'A * matches one folder name'];
        yield 'generated files' => ['Frontend/generated/Pages', "Move 'Frontend/generated/Pages'"];
    }

    #[DataProvider('unsafeFolders')]
    public function testRefusesUnsafeFolders(string $path, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new ProjectLayout(pages: ['modules/*/Pages', $path]);
    }
}
