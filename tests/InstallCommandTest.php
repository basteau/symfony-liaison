<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Tests;

use Kuleuven\Liaison\InstallCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

final class InstallCommandTest extends TestCase
{
    private string $dir;
    private CommandTester $installer;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/liaison-install-' . bin2hex(random_bytes(6));
        $this->installer = new CommandTester(new InstallCommand($this->dir));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testLocalInstallIsRepeatableWithoutARecipeServer(): void
    {
        $this->installer->execute([]);
        $this->installer->assertCommandIsSuccessful();
        foreach (['config/packages/liaison.yaml', 'frontend/app.ts', 'frontend/.gitignore', 'frontend/pages/About.vue', 'vite.config.mts'] as $path) {
            self::assertFileExists("$this->dir/$path");
        }
        $json = (string) file_get_contents("$this->dir/package.json");
        $package = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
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
        $package = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('encore production', $package['scripts']['build']);
        self::assertSame('./custom.ts', $package['imports']['#liaison']);
        self::assertArrayHasKey('#liaison/api', $package['imports']);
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
