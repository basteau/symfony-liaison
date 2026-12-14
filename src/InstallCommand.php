<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

use stdClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

#[AsCommand(name: 'liaison:install', description: 'Set up Vue, Vite and the Symfony UX exports')]
final class InstallCommand extends Command
{
    private const string STARTER = __DIR__ . '/../install';

    public function __construct(
        private readonly string $projectDir,
        private readonly ProjectLayout $layout = new ProjectLayout(),
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $fs = new Filesystem();
        $this->configurePackage($fs, $io);

        // Flex installs these files when the app has a recipe endpoint. Local checkouts use the same starter.
        $files = new Finder()
            ->files()
            ->ignoreDotFiles(false)
            ->in(self::STARTER)
            ->path('#^(config|frontend)/#');
        foreach ($files as $file) {
            $this->copyMissing($fs, $io, $file->getRelativePathname());
        }

        $vite = 'vite.config.mts';
        if (!glob($this->projectDir . '/vite.config.*')) {
            $this->copyMissing($fs, $io, $vite);
        } elseif (
            !is_file($this->projectDir . '/' . $vite)
            || $fs->readFile($this->projectDir . '/' . $vite) !== $this->starter($fs, $vite)
        ) {
            $io->warning(
                'Kept your Vite config. Merge the app entry and plugins from ' . realpath(self::STARTER . '/' . $vite),
            );
        }

        $io->writeln(
            'Run <info>pnpm install && pnpm build</info>. Check ux_translator.dump_directory points to '
            . $this->layout->generated
            . '/translations.',
        );

        return self::SUCCESS;
    }

    private function copyMissing(Filesystem $fs, SymfonyStyle $io, string $path): void
    {
        $destination = match ($path) {
            'frontend/pages/About.vue' => ($this->layout->pages['*'] ?? array_first($this->layout->pages))
                . '/About.vue',
            'frontend/.gitignore' => dirname($this->layout->generated) . '/.gitignore',
            default => str_starts_with($path, 'frontend/') ? $this->layout->frontend . substr($path, 8) : $path,
        };
        $target = $this->projectDir . '/' . $destination;
        if (!file_exists($target) && !is_link($target)) {
            $fs->dumpFile($target, $this->starter($fs, $path));
            $io->writeln("Created $destination");
        }
    }

    private function starter(Filesystem $fs, string $path): string
    {
        $source = $fs->readFile(self::STARTER . '/' . $path);
        $frontend = $this->layout->frontend;
        if ($path === 'frontend/tsconfig.json') {
            $includes = ['**/*.ts', '**/*.vue', Path::makeRelative('/vite.config.mts', '/' . $frontend)];
            foreach ($this->layout->pages as $pageDir) {
                if (!str_starts_with($pageDir, $frontend . '/')) {
                    $includes[] = Path::makeRelative('/' . $pageDir, '/' . $frontend) . '/**/*.vue';
                }
            }
            $config = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
            $config['include'] = $includes;
            return json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        }
        return strtr($source, [
            'frontend/generated' => $this->layout->generated,
            './frontend/app.ts' => "./$frontend/app.ts",
            '/generated/' => '/' . basename($this->layout->generated) . '/',
        ]);
    }

    private function configurePackage(Filesystem $fs, SymfonyStyle $io): void
    {
        $package = $this->projectDir . '/package.json';
        $original = is_file($package) ? $fs->readFile($package) : null;
        $app = json_decode($original ?? '{"private":true,"type":"module"}', flags: JSON_THROW_ON_ERROR);
        $defaults = json_decode($fs->readFile(self::STARTER . '/package.json'), flags: JSON_THROW_ON_ERROR);
        $defaults->imports = (object) $this->layout->imports();
        foreach (['build:ssr', 'typecheck'] as $script) {
            $defaults->scripts->{$script} = str_replace(
                'frontend',
                $this->layout->frontend,
                $defaults->scripts->{$script},
            );
        }

        // A Composer path repository points at the checkout containing the local npm package.
        $vue = dirname(__DIR__) . '/packages/vue';
        if (is_file("$vue/package.json")) {
            $defaults->dependencies->{'@kuleuven/liaison-vue'} = 'file:' . Path::makeRelative($vue, $this->projectDir);
        }

        $changed = false;
        foreach ([
            '#liaison/api' => './frontend/generated/api.ts',
            '#liaison/types' => './frontend/generated/contracts.ts',
        ] as $alias => $previous) {
            if (($app->imports->{$alias} ?? null) === $previous) {
                unset($app->imports->{$alias});
                $changed = true;
            } elseif (isset($app->imports->{$alias})) {
                $io->warning("Conflict: kept custom imports.$alias. Remove or migrate this alias before generation.");
            }
        }
        $previousGenerate = 'php bin/console ux:router:warm-cache && php bin/console ux:translator:warm-cache && php bin/console liaison:generate';
        if (($app->scripts->generate ?? null) === $previousGenerate) {
            $app->scripts->generate = $defaults->scripts->generate;
            $changed = true;
        }
        foreach ($defaults as $section => $entries) {
            $app->{$section} ??= new stdClass();
            foreach ($entries as $key => $value) {
                if (
                    in_array($section, ['dependencies', 'devDependencies'], true)
                    && (isset($app->dependencies->{$key}) || isset($app->devDependencies->{$key}))
                ) {
                    continue;
                }
                if (isset($app->{$section}->{$key})) {
                    if ($app->{$section}->{$key} !== $value) {
                        $io->warning("Kept $section.$key. Liaison expects $value");
                    }
                    continue;
                }
                $app->{$section}->{$key} = $value;
                $changed = true;
            }
        }

        if ($changed) {
            $fs->dumpFile(
                $package,
                json_encode($app, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
            );
            $io->writeln('Updated package.json');
        }
    }
}
