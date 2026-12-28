<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests\Generation;

use Basteau\Liaison\Generation\PageSources;
use Basteau\Liaison\ProjectLayout;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PageSourcesTest extends TestCase
{
    private const PROPS = "export type Props = { id: string }\n";

    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/liaison-pages-' . bin2hex(random_bytes(8));
        mkdir($this->project);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    /**
     * @param list<string> $files
     * @param list<string> $rendered
     * @param array<string, string> $locations
     * @return array<string, string>
     */
    private function modules(array $files, array $rendered = [], array $locations = []): array
    {
        foreach ($files as $file) {
            (new Filesystem())->dumpFile("$this->project/$file", '');
        }
        $contracts = [];
        foreach ($rendered as $name) {
            $contracts["pages/$name.d.ts"] = self::PROPS;
        }
        $layout = new ProjectLayout('ui/web', pages: ['ui/web/pages', 'modules/*/Pages']);

        return (new PageSources($layout))->modules($this->project, $contracts, $locations);
    }

    public function testImportsEveryFrameworkAndChecksOnlyRenderedPages(): void
    {
        $modules = $this->modules([
            'ui/web/pages/About.vue',
            'ui/web/pages/Projects/Show.svelte',
            'ui/web/pages/Projects/Show.test.tsx',
            'ui/web/pages/Projects/labels.ts',
            'modules/Catalog/Pages/Items/Edit.tsx',
        ], ['Catalog/Items/Edit', 'Projects/Show']);
        self::assertSame(<<<'TS'
            export const pages = {
              'About': () => import('../pages/About.vue'),
              'Catalog/Items/Edit': () => import('../../../modules/Catalog/Pages/Items/Edit.tsx'),
              'Projects/Show': () => import('../pages/Projects/Show.svelte'),
            }

            TS, $modules['pages.ts']);
        $checks = $modules['pages.check.ts'];
        self::assertStringContainsString(
            "Check<typeof import('../pages/Projects/Show.svelte').default, import('./pages/Projects/Show').Props & Shared>",
            $checks,
        );
        self::assertStringContainsString("import('./pages/Catalog/Items/Edit').Props", $checks);
        self::assertStringNotContainsString('About', $checks);
    }

    public function testExplainsAMissingPage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            "src/ShowController.php:9 renders 'Projects/Shw', but ui/web/pages/Projects/Shw.vue does not exist.",
        );
        $this->modules(
            ['ui/web/pages/Projects/Show.vue'],
            ['Projects/Shw'],
            [
                'Projects/Shw' => 'src/ShowController.php:9',
            ],
        );
    }

    public function testExplainsAMissingPageOfAModule(): void
    {
        $layout = new ProjectLayout('ui/web', pages: ['modules/*/Pages']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('but modules/Catalog/Pages/Items/Show.{vue,tsx,svelte} does not exist.');
        (new PageSources($layout))->modules($this->project, ['pages/Catalog/Items/Show.d.ts' => '']);
    }

    public function testRejectsTwoFilesForOnePage(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Duplicate page 'Catalog/Show'");
        $this->modules(['ui/web/pages/Catalog/Show.vue', 'modules/Catalog/Pages/Show.tsx']);
    }
}
