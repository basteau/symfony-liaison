<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\DeclarationMap;
use Basteau\Liaison\Generation\SourceLocation;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;

final class DeclarationMapTest extends TestCase
{
    public function testMapsEachMarkToItsPhpLine(): void
    {
        $name = DeclarationMap::mark('src/Dto/Item.php:3');
        $type = DeclarationMap::mark('src/State.php:40');
        $source = DeclarationMap::embed(
            "import type { State } from './State'\nexport type {$name}Item = { {$type}state: State$type }\n",
            '/app',
            '/app/ui/generated/App/Item.d.ts',
        );
        [$code, $map] = explode('//# sourceMappingURL=data:application/json;charset=utf-8;base64,', $source);
        self::assertSame("import type { State } from './State'\nexport type Item = { state: State }\n", $code);
        self::assertSame(
            [
                'version' => 3,
                'file' => 'Item.d.ts',
                'sources' => ['../../../src/Dto/Item.php', '../../../src/State.php'],
                'names' => [],
                // Column 12 is line 3 of the first file. Columns 21 and 33 are line 40 of the second file.
                'mappings' => ';YAEA,SCqCA,YAAA',
            ],
            json_decode((string) base64_decode($map, true), true),
        );
    }

    public function testKeepsAFileWithoutMarks(): void
    {
        self::assertSame("export {}\n", DeclarationMap::embed("export {}\n", '/app', '/app/a.d.ts'));
    }

    public function testFindsTheDeclarationInsteadOfAnEarlierOrLaterUse(): void
    {
        $locations = new SourceLocation(__DIR__);
        $lines = file(__FILE__, FILE_IGNORE_NEW_LINES) ?: [];
        foreach ([
            'final class Located' => new ReflectionClass(Located::class),
            'public string $name,' => new ReflectionProperty(Located::class, 'name'),
            'public ?string $note = null;' => new ReflectionProperty(Located::class, 'note'),
            'public function label(): string' => new ReflectionMethod(Located::class, 'label'),
            'public function rename(string $note): void' => new ReflectionParameter([Located::class, 'rename'], 'note'),
            'case Open = 1;' => new ReflectionClassConstant(Phase::class, 'Open'),
        ] as $code => $source) {
            $location = (string) $locations->of($source);
            self::assertStringStartsWith('DeclarationMapTest.php:', $location);
            self::assertSame($code, trim($lines[(int) substr($location, 23) - 1]));
        }
        self::assertNull($locations->of(new ReflectionClass(\ArrayObject::class)));
    }
}

final class Earlier
{
    public string $name = '';
    public ?string $note = '';
}

final class Located
{
    public ?string $note = null;

    public function __construct(
        #[\SensitiveParameter]
        public string $name,
    ) {}

    public function label(): string
    {
        return $this->name;
    }

    public function rename(string $note): void
    {
        $this->note = $note;
    }
}

enum Phase: int
{
    case Closed = 0;
    case Open = 1;
}
