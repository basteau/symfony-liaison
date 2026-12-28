<?php

declare(strict_types=1);

namespace Basteau\Liaison\Tests;

use Basteau\Liaison\InstallCommand;
use Basteau\Liaison\ProjectLayout;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

final class InstallCommandTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/liaison-install-' . bin2hex(random_bytes(8));
        mkdir($this->project);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    public function testScaffoldsStandaloneFrontendAndPreservesBytesAndMtimesOnRerun(): void
    {
        $command = new CommandTester(new InstallCommand($this->project, new ProjectLayout()));
        self::assertSame(0, $command->execute(['framework' => 'vue']));
        $package = $this->json('frontend/package.json');
        self::assertIsArray($package['imports']);
        self::assertIsArray($package['scripts']);
        self::assertSame('./generated/liaison.ts', $package['imports']['#liaison']);
        self::assertSame('./generated/*.js', $package['imports']['#liaison/*']);
        self::assertStringContainsString(
            'import { createInertiaApp } from "@inertiajs/vue3";',
            (new Filesystem())->readFile($this->project . '/frontend/app.ts'),
        );
        self::assertStringContainsString(
            'import { serve } from "#liaison/server";',
            (new Filesystem())->readFile($this->project . '/frontend/ssr.ts'),
        );
        self::assertSame('node --run generate && vite', $package['scripts']['dev']);
        self::assertSame('node --run generate && vue-tsc --noEmit && vite build', $package['scripts']['build']);
        self::assertSame('vite build --ssr ssr.ts', $package['scripts']['build:ssr']);
        self::assertSame("*\n!.gitignore\n", file_get_contents($this->project . '/public/liaison/.gitignore'));
        self::assertFileDoesNotExist($this->project . '/frontend/runtime');
        self::assertFileDoesNotExist($this->project . '/config');

        $files = glob($this->project . '/frontend/*.*');
        self::assertIsArray($files);
        $before = [];
        foreach ($files as $file) {
            touch($file, 1_600_000_000);
            $before[$file] = file_get_contents($file);
        }
        self::assertSame(0, $command->execute(['framework' => 'vue']));
        self::assertStringNotContainsString('Created', $command->getDisplay());
        self::assertStringNotContainsString('proposed replacement', $command->getDisplay());
        foreach ($before as $file => $contents) {
            clearstatcache(true, $file);
            self::assertSame($contents, file_get_contents($file));
            self::assertSame(1_600_000_000, filemtime($file));
        }
    }

    public function testEveryFrameworkGetsItsOwnCompleteStarter(): void
    {
        $filesystem = new Filesystem();
        foreach ([
            'vue' => ['vue3', 'app.ts', 'vue', 'vue-tsc --noEmit'],
            'react' => ['react', 'app.tsx', 'tsx', 'tsc --noEmit'],
            'svelte' => ['svelte', 'app.ts', 'svelte', 'svelte-check --tsconfig ./tsconfig.json'],
        ] as $framework => [$adapter, $app, $extension, $check]) {
            $layout = new ProjectLayout("ui/$framework", pages: ["ui/$framework/pages", "modules/$framework"]);
            $command = new CommandTester(new InstallCommand($this->project, $layout));
            self::assertSame(0, $command->execute(['framework' => $framework]));
            $package = $this->json("ui/$framework/package.json");
            self::assertIsArray($package['dependencies']);
            self::assertIsArray($package['scripts']);
            $adapters = array_filter(
                array_keys($package['dependencies']),
                static fn(int|string $name): bool => str_starts_with((string) $name, '@inertiajs/'),
            );
            self::assertEqualsCanonicalizing(['@inertiajs/core', "@inertiajs/$adapter"], $adapters);
            self::assertSame("node --run generate && $check", $package['scripts']['typecheck']);
            $typescript = $this->json("ui/$framework/tsconfig.json");
            self::assertIsArray($typescript['include']);
            self::assertContains("../../modules/$framework/**/*.$extension", $typescript['include']);
            self::assertStringContainsString(
                "\"@inertiajs/$adapter\"",
                $filesystem->readFile("$this->project/ui/$framework/$app"),
            );
            self::assertStringContainsString(
                "new URL(\"$app\", import.meta.url)",
                $filesystem->readFile("$this->project/ui/$framework/vite.config.mts"),
            );
            self::assertFileExists("$this->project/ui/$framework/ssr.ts");
            self::assertFileExists("$this->project/ui/$framework/.gitignore");
            // The example app runs the component that the installer writes.
            $example = $framework === 'vue' ? 'frontend' : $framework;
            self::assertFileEquals(
                dirname(__DIR__) . "/fixtures/app/$example/components/Field.$extension",
                "$this->project/ui/$framework/components/Field.$extension",
            );
        }
    }

    public function testAsksForTheFrameworkAndRejectsAnUnknownOne(): void
    {
        $command = new CommandTester(new InstallCommand($this->project, new ProjectLayout()));
        self::assertSame(2, $command->execute(['framework' => 'angular']));
        self::assertStringContainsString('vue, react, svelte', $command->getDisplay());
        self::assertDirectoryDoesNotExist($this->project . '/frontend');
        $command->setInputs(['svelte', 'yes']);
        self::assertSame(0, $command->execute([]));
        self::assertFileExists($this->project . '/config/packages/liaison.yaml');
        self::assertStringContainsString(
            '@inertiajs/svelte',
            (new Filesystem())->readFile($this->project . '/frontend/app.ts'),
        );
    }

    public function testTurnsOnServerRenderingWithoutTouchingExistingConfiguration(): void
    {
        $config = $this->project . '/config/packages/liaison.yaml';
        $command = new CommandTester(new InstallCommand($this->project, new ProjectLayout()));
        self::assertSame(2, $command->execute(['framework' => 'vue', '--ssr' => 'podman']));
        self::assertDirectoryDoesNotExist($this->project . '/frontend');

        self::assertSame(0, $command->execute(['framework' => 'vue', '--ssr' => null]));
        self::assertSame(['when@prod' => ['liaison' => ['ssr' => true]]], Yaml::parseFile($config));
        self::assertFileDoesNotExist($this->project . '/Dockerfile.ssr');
        // This package has the client as a development dependency only, which production doesn't install.
        self::assertStringContainsString('composer require symfony/http-client', $command->getDisplay());
        self::assertSame(0, $command->execute(['framework' => 'vue', '--ssr' => null]));
        self::assertStringNotContainsString('Merge this', $command->getDisplay());

        file_put_contents($config, "liaison:\n    error_page: Error\n");
        self::assertSame(0, $command->execute(['framework' => 'vue', '--ssr' => null]));
        self::assertSame("liaison:\n    error_page: Error\n", file_get_contents($config));
        self::assertStringContainsString("when@prod:\n    liaison:\n        ssr: true\n", $command->getDisplay());
    }

    public function testRunsTheRendererInDocker(): void
    {
        $layout = new ProjectLayout('ui/Customer Portal');
        $command = new CommandTester(new InstallCommand($this->project, $layout));
        self::assertSame(0, $command->execute(['framework' => 'vue', '--ssr' => 'docker']));
        self::assertSame(
            ['when@prod' => ['liaison' => ['ssr' => ['url' => 'http://ssr:13714']]]],
            Yaml::parseFile($this->project . '/config/packages/liaison.yaml'),
        );
        self::assertStringContainsString(
            'COPY ["ui/Customer Portal/dist/ssr/","./dist/ssr/"]',
            (new Filesystem())->readFile($this->project . '/Dockerfile.ssr'),
        );
        self::assertStringContainsString('dockerfile: Dockerfile.ssr', $command->getDisplay());
        self::assertFileDoesNotExist($this->project . '/compose.yaml');
    }

    public function testNestedPathsUseConfiguredPagesAndWatchCustomModulesAndDtos(): void
    {
        file_put_contents($this->project . '/vite.config.js', data: '// host');
        $layout = new ProjectLayout('ui/Customer Portal', ['packages/*/Dto'], ['views/screens', 'modules/*/UI/Pages']);
        $command = new CommandTester(new InstallCommand($this->project, $layout));
        self::assertSame(0, $command->execute(['framework' => 'vue']));
        $package = $this->json('ui/Customer Portal/package.json');
        self::assertIsArray($package['scripts']);
        self::assertSame("php '../../bin/console' liaison:generate", $package['scripts']['generate']);
        $typescript = $this->json('ui/Customer Portal/tsconfig.json');
        self::assertIsArray($typescript['include']);
        self::assertContains('../../views/screens/**/*.vue', $typescript['include']);
        self::assertContains('../../modules/*/UI/Pages/**/*.vue', $typescript['include']);
        $vite = (new Filesystem())->readFile($this->project . '/ui/Customer Portal/vite.config.mts');
        self::assertStringContainsString('new URL("../../", import.meta.url)', $vite);
        self::assertStringContainsString('new URL("../../public/liaison/", import.meta.url)', $vite);
        self::assertStringContainsString('"modules/*/UI/Pages"', $vite);
        self::assertStringContainsString('"packages/*/Dto"', $vite);
        self::assertStringContainsString('/frontend/runtime/vite.ts"', $vite);
        self::assertStringContainsString('emptyOutDir: false', $vite);
        self::assertStringContainsString('"views/screens"', $vite);
    }

    public function testRejectsCompetingViteConfigsBeforeWritingAnyFiles(): void
    {
        $layout = new ProjectLayout('ui/web', pages: ['views']);
        $command = new CommandTester(new InstallCommand($this->project, $layout));
        mkdir($this->project . '/ui/web', recursive: true);
        foreach (['js', 'mjs', 'ts', 'cjs', 'cts'] as $extension) {
            $relative = 'ui/web/vite.config.' . $extension;
            $path = $this->project . '/' . $relative;
            file_put_contents($path, data: '// host');
            self::assertSame(1, $command->execute(['framework' => 'vue']));
            self::assertStringContainsString($relative, $command->getDisplay());
            self::assertStringContainsString('liaison.frontend_dir', $command->getDisplay());
            self::assertSame('// host', file_get_contents($path));
            self::assertSame(['.', '..', basename($path)], scandir(dirname($path)));
            self::assertDirectoryDoesNotExist($this->project . '/views');
            unlink($path);
        }
    }

    public function testShowsDiffsWithoutOverwritingExistingHostFiles(): void
    {
        mkdir($this->project . '/frontend');
        file_put_contents($this->project . '/frontend/package.json', "{\"host\": true}\n");
        file_put_contents($this->project . '/frontend/vite.config.mts', "// host bundler\n");
        file_put_contents($this->project . '/frontend/pnpm-lock.yaml', 'host lock');
        $command = new CommandTester(new InstallCommand($this->project, new ProjectLayout()));
        self::assertSame(0, $command->execute(['framework' => 'vue']));
        self::assertSame("{\"host\": true}\n", file_get_contents($this->project . '/frontend/package.json'));
        self::assertSame("// host bundler\n", file_get_contents($this->project . '/frontend/vite.config.mts'));
        self::assertSame('host lock', file_get_contents($this->project . '/frontend/pnpm-lock.yaml'));
        self::assertStringContainsString('--- frontend/package.json (existing)', $command->getDisplay());
        self::assertStringContainsString('+++ frontend/package.json (proposed)', $command->getDisplay());
        self::assertStringContainsString('-{"host": true}', $command->getDisplay());
        self::assertStringContainsString('Preserved 2 existing file(s)', $command->getDisplay());
    }

    public function testMarksOnlyTheChangedLinesOfACustomizedFile(): void
    {
        $command = new CommandTester(new InstallCommand($this->project, new ProjectLayout()));
        $command->execute(['framework' => 'vue']);
        $file = $this->project . '/frontend/tsconfig.json';
        $starter = explode("\n", (new Filesystem())->readFile($file));
        // One changed line, one added line and one removed line.
        $custom = $starter;
        $custom[1] = '  "host": true,';
        array_splice($custom, 3, 0, ['  "added": true,']);
        array_splice($custom, -3, 1);
        file_put_contents($file, implode("\n", $custom));

        $command->execute(['framework' => 'vue']);
        $marked = array_values(preg_grep('~^[-+](?![-+])~', explode("\n", $command->getDisplay())) ?: []);
        self::assertSame(
            ['-  "host": true,', '+' . $starter[1], '-  "added": true,', '+' . $starter[count($starter) - 3]],
            $marked,
        );
        self::assertStringContainsString("\n " . $starter[2] . "\n", $command->getDisplay());
    }

    public function testDoesNotWriteThroughHostSymlinks(): void
    {
        mkdir($this->project . '/host');
        symlink($this->project . '/host', $this->project . '/frontend');
        $command = new CommandTester(new InstallCommand($this->project, new ProjectLayout()));
        self::assertSame(0, $command->execute(['framework' => 'vue']));
        self::assertSame([], glob($this->project . '/host/*'));
        self::assertStringContainsString('symbolic link', $command->getDisplay());
    }

    /** @return array<array-key, mixed> */
    private function json(string $file): array
    {
        $json = json_decode(
            (new Filesystem())->readFile($this->project . '/' . $file),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($json);

        return $json;
    }
}
