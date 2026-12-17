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
        self::assertSame(['*' => 'ui/Customer Portal/pages'], $layout->pages);
        self::assertSame([], $layout->dtos);
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeOutput(): iterable
    {
        yield 'absolute' => ['/outside'];
        yield 'traversal' => ['app/../other'];
        yield 'frontend' => ['liaison/frontend'];
        yield 'page ancestor' => ['modules'];
        yield 'DTO ancestor' => ['src'];
    }

    #[DataProvider('unsafeOutput')]
    public function testRefusesUnsafeOutput(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ProjectLayout(generated: $path, dtos: ['src/Dto'], pages: ['Catalog' => 'modules/Catalog/UI']);
    }
}
