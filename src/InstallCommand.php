<?php

declare(strict_types=1);

namespace Kuleuven\Liaison;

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
    private readonly Starter $starter;

    public function __construct(
        private readonly string $projectDir,
        private readonly ProjectLayout $layout = new ProjectLayout(),
    ) {
        parent::__construct();
        $this->starter = new Starter($layout, new Filesystem());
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
            ->in(Starter::DIRECTORY)
            ->path('#^(config|frontend)/#');
        foreach ($files as $file) {
            $this->copyMissing($fs, $io, $file->getRelativePathname());
        }

        $vite = 'vite.config.mts';
        if (!glob($this->projectDir . '/vite.config.*')) {
            $this->copyMissing($fs, $io, $vite);
        } elseif (
            !is_file($this->projectDir . '/' . $vite)
            || $fs->readFile($this->projectDir . '/' . $vite) !== $this->starter->render($vite)
        ) {
            $io->warning(
                'Kept your Vite config. Merge the app entry and plugins from '
                    . realpath(Starter::DIRECTORY . '/' . $vite),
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
            $fs->dumpFile($target, $this->starter->render($path));
            $io->writeln("Created $destination");
        }
    }

    private function configurePackage(Filesystem $fs, SymfonyStyle $io): void
    {
        $package = $this->projectDir . '/package.json';
        $original = is_file($package) ? $fs->readFile($package) : null;
        $app = json_decode($original ?? '{"private":true,"type":"module"}', flags: JSON_THROW_ON_ERROR);
        if (!$app instanceof \stdClass) {
            throw new \LogicException('Expected an object in package.json.');
        }
        /** @var array<string, array<string, string>> $defaults */
        $defaults = json_decode($fs->readFile(Starter::DIRECTORY . '/package.json'), true, flags: JSON_THROW_ON_ERROR);
        $defaults['imports'] = $this->layout->imports();
        foreach (['build:ssr', 'typecheck'] as $script) {
            $defaults['scripts'][$script] = str_replace(
                'frontend',
                $this->layout->frontend,
                $defaults['scripts'][$script],
            );
        }

        // A Composer path repository points at the checkout containing the local npm package.
        $vue = dirname(__DIR__) . '/packages/vue';
        if (is_file("$vue/package.json")) {
            $defaults['dependencies']['@kuleuven/liaison-vue'] = 'file:' . Path::makeRelative($vue, $this->projectDir);
        }
        $before = json_encode($app, JSON_THROW_ON_ERROR);
        PackageDefaults::merge($app, $defaults, $io);
        if (json_encode($app, JSON_THROW_ON_ERROR) !== $before) {
            $fs->dumpFile(
                $package,
                json_encode($app, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
            );
            $io->writeln('Updated package.json');
        }
    }
}
