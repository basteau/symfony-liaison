<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests;

use InvalidArgumentException;
use Kuleuven\Liaison\InstallCommand;
use Kuleuven\Liaison\ProjectLayout;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

final class InstallCommandTest extends TestCase
{
    private string $dir;
    private CommandTester $installer;

    /** @return array<string, array<string, string>> */
    private function package(string $json): array
    {
        /** @var array<string, array<string, string>> $package */
        $package = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        return $package;
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/liaison-install-' . bin2hex(random_bytes(6));
        $this->installer = new CommandTester(new InstallCommand($this->dir));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
    }

    public function testLocalInstallIsRepeatableWithoutARecipeServer(): void
    {
        $this->installer->execute([]);
        $this->installer->assertCommandIsSuccessful();
        foreach ([
            'config/packages/liaison.yaml',
            'frontend/app.ts',
            'frontend/.gitignore',
            'frontend/pages/About.vue',
            'vite.config.mts',
        ] as $path) {
            self::assertFileExists("$this->dir/$path");
        }
        $json = (string) file_get_contents("$this->dir/package.json");
        $package = $this->package($json);
        self::assertSame('./frontend/generated/liaison.ts', $package['imports']['#liaison']);
        self::assertSame(
            'file:' . Path::makeRelative(dirname(__DIR__) . '/packages/vue', $this->dir),
            $package['dependencies']['@kuleuven/liaison-vue'],
        );

        $this->installer->execute([]);
        $this->installer->assertCommandIsSuccessful();
        self::assertSame($json, file_get_contents("$this->dir/package.json"));
        self::assertStringNotContainsString('Created', $this->installer->getDisplay());
    }

    public function testGeneratedDirectoryCannotHideOrOverwriteSourceFiles(): void
    {
        foreach (['assets', 'assets/web', 'modules/Catalog', 'src/Dto'] as $directory) {
            try {
                new ProjectLayout('assets/web', $directory, pages: ['Catalog' => 'modules/Catalog/Pages']);
                self::fail("Expected a dedicated generated directory, got $directory.");
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('generated_dir', $error->getMessage());
            }
        }
    }

    public function testExistingIgnoreRulesSurviveInstallation(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile("$this->dir/frontend/.gitignore", '/local/');
        $this->installer->execute([]);
        $this->installer->execute([]);
        self::assertSame("/local/\n/generated/\n", $fs->readFile("$this->dir/frontend/.gitignore"));
    }

    public function testInstallerDoesNotAppendThroughAnIgnoreFileSymlink(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile("$this->dir/host", 'host rules');
        $fs->symlink("$this->dir/host", "$this->dir/frontend/.gitignore");
        $this->installer->execute([]);
        self::assertSame('host rules', $fs->readFile("$this->dir/host"));
        self::assertStringContainsString('Skipped symlink', $this->installer->getDisplay());
    }

    public function testMigratesOnlyPreviousDefaultAliases(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile(
            "$this->dir/package.json",
            '{"imports":{"#liaison/api":"./frontend/generated/api.ts","#liaison/types":"./custom-types.ts","#liaison/*":"./custom/*.ts"}}',
        );
        $this->installer->execute([]);
        $package = $this->package($fs->readFile("$this->dir/package.json"));
        self::assertArrayNotHasKey('#liaison/api', $package['imports']);
        self::assertSame('./custom-types.ts', $package['imports']['#liaison/types']);
        self::assertSame('./custom/*.ts', $package['imports']['#liaison/*']);
        self::assertStringContainsString(
            'Conflict: kept custom imports.#liaison/types',
            $this->installer->getDisplay(),
        );
    }

    public function testSliceLayoutInstallsIntoTheConfiguredRoots(): void
    {
        $layout = new ProjectLayout(
            'assets/web',
            'assets/contracts',
            ['modules/Catalog/Read'],
            ['Catalog' => 'modules/Catalog/UI'],
            ['*' => 'Company\\Web', 'Catalog' => 'Company\\Catalog'],
        );
        $installer = new CommandTester(new InstallCommand($this->dir, $layout));
        $installer->execute([]);
        $installer->execute([]);
        self::assertStringNotContainsString('Created', $installer->getDisplay());
        self::assertDirectoryDoesNotExist("$this->dir/frontend");
        self::assertFileExists("$this->dir/modules/Catalog/UI/About.vue");
        $fs = new Filesystem();
        self::assertSame("/contracts/\n", $fs->readFile("$this->dir/assets/.gitignore"));
        self::assertStringContainsString('assets/web/app.ts', $fs->readFile("$this->dir/vite.config.mts"));
        self::assertStringContainsString(
            '../../modules/Catalog/UI/**/*.vue',
            $fs->readFile("$this->dir/assets/web/tsconfig.json"),
        );
        self::assertStringContainsString(
            'assets/contracts/translations',
            $fs->readFile("$this->dir/config/packages/liaison.yaml"),
        );
        $package = $fs->readFile("$this->dir/package.json");
        self::assertStringContainsString('"#liaison/Catalog/*": "./assets/contracts/Company/Catalog/*.ts"', $package);
        self::assertStringContainsString('"#liaison/*": "./assets/contracts/Company/Web/*.ts"', $package);
        self::assertStringContainsString('assets/web/ssr.ts', $package);
    }

    public function testKeepsExistingFrontendAndReportsConflicts(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile("$this->dir/package.json", <<<'JSON'
            {
                "scripts": {"build": "encore production"},
                "imports": {"#liaison": "./custom.ts"},
                "devDependencies": {"vue": "3.5.0"},
                "custom": {}
            }
            JSON);
        $fs->dumpFile("$this->dir/vite.config.js", 'export default {}');
        $fs->dumpFile("$this->dir/frontend/app.ts", 'start()');
        $fs->dumpFile("$this->dir/config/packages/liaison.yaml", 'liaison: {ssr: true}');

        $this->installer->execute([]);
        $this->installer->assertCommandIsSuccessful();
        $json = $fs->readFile("$this->dir/package.json");
        $package = $this->package($json);
        self::assertSame('encore production', $package['scripts']['build']);
        self::assertSame('./custom.ts', $package['imports']['#liaison']);
        self::assertArrayHasKey('#liaison/*', $package['imports']);
        self::assertSame('3.5.0', $package['devDependencies']['vue']);
        self::assertArrayNotHasKey('vue', $package['dependencies']);
        self::assertStringContainsString('"custom": {}', $json);
        self::assertFileDoesNotExist("$this->dir/vite.config.mts");
        self::assertSame('start()', $fs->readFile("$this->dir/frontend/app.ts"));
        self::assertSame('liaison: {ssr: true}', $fs->readFile("$this->dir/config/packages/liaison.yaml"));
        $output = $this->installer->getDisplay();
        self::assertStringContainsString('scripts.build', $output);
        self::assertStringContainsString('imports.#liaison', $output);
        self::assertStringContainsString('Vite config', $output);
    }
}
