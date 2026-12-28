<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

#[AsCommand(
    name: 'liaison:install',
    description: 'Scaffold an app-owned Liaison frontend without overwriting existing files',
)]
final class InstallCommand extends Command
{
    /** Each name is a complete starter in the package's frontend directory. */
    private const FRAMEWORKS = ['vue', 'react', 'svelte'];

    public function __construct(
        private readonly string $projectDir,
        private readonly ProjectLayout $layout,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'framework',
            InputArgument::REQUIRED,
            'Frontend framework: ' . implode(', ', self::FRAMEWORKS),
            suggestedValues: self::FRAMEWORKS,
        );
        $this->addOption(
            'ssr',
            null,
            InputOption::VALUE_OPTIONAL,
            'Turn on server rendering in production. Use --ssr=docker to run the renderer in a container',
            false,
            ['docker'],
        );
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if ($input->getArgument('framework') === null) {
            $style = new SymfonyStyle($input, $output);
            $input->setArgument('framework', $style->choice('Which frontend framework do you use?', self::FRAMEWORKS));
            if ($input->getOption('ssr') === false && $style->confirm('Use server rendering in production?', false)) {
                $input->setOption('ssr', null);
            }
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $framework = $input->getArgument('framework');
        if (!is_string($framework) || !in_array($framework, self::FRAMEWORKS, true)) {
            $output->writeln('Choose one framework: ' . implode(', ', self::FRAMEWORKS) . '.');

            return self::INVALID;
        }
        // Symfony passes null for --ssr without a value.
        $ssr = $input->getOption('ssr');
        if (!in_array($ssr, [false, null, 'docker'], true)) {
            $output->writeln('Use --ssr or --ssr=docker.');

            return self::INVALID;
        }
        $setup = $ssr === false ? null : new SsrSetup($this->projectDir, $this->layout->frontend, $ssr === 'docker');

        $competing = $this->competingConfig();
        if ($competing !== null) {
            $output->writeln([
                "Found {$competing}. Refusing to add a competing vite.config.mts. No files were written.",
                'Choose a separate liaison.frontend_dir or integrate Liaison into your existing Vite config.',
            ], OutputInterface::OUTPUT_RAW);

            return self::FAILURE;
        }

        $conflicts = 0;
        foreach ($this->scaffold($framework, $setup) as $relative => $contents) {
            $path = $this->projectDir . '/' . $relative;
            if ($this->hasSymlink($path) || is_dir($path)) {
                $output->writeln("Preserved {$relative} (directory or symbolic link).", OutputInterface::OUTPUT_RAW);
                ++$conflicts;
                continue;
            }
            if (is_file($path)) {
                $existing = file_get_contents($path);
                if ($existing !== $contents) {
                    ++$conflicts;
                    $this->diff($output, $relative, (string) $existing, $contents);
                }
                continue;
            }
            (new Filesystem())->mkdir(dirname($path));
            // Exclusive creation also preserves files created since the existence check.
            $file = fopen($path, 'x');
            if ($file === false) {
                $output->writeln("Could not create {$relative}; nothing was overwritten.", OutputInterface::OUTPUT_RAW);
                return self::FAILURE;
            }
            try {
                if (fwrite($file, $contents) !== strlen($contents)) {
                    $output->writeln("Could not finish writing {$relative}.", OutputInterface::OUTPUT_RAW);
                    return self::FAILURE;
                }
            } finally {
                fclose($file);
            }
            $output->writeln("Created {$relative}", OutputInterface::OUTPUT_RAW);
        }

        if ($conflicts !== 0) {
            $output->writeln(
                "Preserved {$conflicts} existing file(s). Review the proposed diffs before running the frontend.",
            );
        }
        $output->writeln($setup?->steps() ?? [], OutputInterface::OUTPUT_RAW);
        $frontend = escapeshellarg($this->layout->frontend);
        $output->writeln([
            'Next, add a controller and a page. Then start vite:',
            "pnpm --dir $frontend run dev",
        ], OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    private function competingConfig(): ?string
    {
        return array_find(
            array_map(fn(string $extension): string => $this->layout->frontend . '/vite.config.' . $extension, [
                'js',
                'mjs',
                'ts',
                'cjs',
                'cts',
            ]),
            fn(string $relative): bool => (
                file_exists($this->projectDir . '/' . $relative) || is_link($this->projectDir . '/' . $relative)
            ),
        );
    }

    /** @return array<string, string> */
    private function scaffold(string $framework, ?SsrSetup $setup): array
    {
        $filesystem = new Filesystem();
        $source = dirname(__DIR__, 2) . '/frontend';
        $starter = "$source/$framework";
        $extension = $framework === 'react' ? 'tsx' : $framework;
        $frontend = $this->projectDir . '/' . $this->layout->frontend;
        $relativeRoot = Path::makeRelative($this->projectDir, $frontend);
        /** @var array{scripts: array<string, string>} $manifest Package-owned scaffold. */
        $manifest = json_decode($filesystem->readFile($starter . '/package.json'), true, flags: JSON_THROW_ON_ERROR);
        // Quote the console path for nested frontend names containing spaces.
        $manifest['scripts']['generate'] =
            'php ' . escapeshellarg($relativeRoot . '/bin/console') . ' liaison:generate';

        /** @var array{include: list<string>} $typescript Package-owned scaffold. */
        $typescript = json_decode($filesystem->readFile($starter . '/tsconfig.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($this->layout->pages as $dir) {
            $relative = Path::makeRelative($this->projectDir . '/' . $dir, $frontend);
            $typescript['include'][] = "$relative/**/*.$extension";
        }
        $typescript['include'] = array_values(array_unique($typescript['include']));

        // The plugin already watches these.
        $watch = array_values(array_diff([
            Path::makeRelative(dirname(__DIR__, 2), $this->projectDir),
            ...$this->layout->pages,
            ...$this->layout->dtos,
            ...$this->layout->analysis,
        ], ['vendor/basteau/symfony-liaison', 'frontend/pages', 'src', 'modules']));
        $vite = str_replace(
            [
                '"../vendor/basteau/symfony-liaison/frontend/runtime/vite.ts"',
                'new URL("../", import.meta.url)',
                'new URL("../public/liaison/", import.meta.url)',
                'liaison({ projectDir })',
            ],
            [
                $this->json('./' . Path::makeRelative($source . '/runtime/vite.ts', $frontend)),
                'new URL(' . $this->json($relativeRoot . '/') . ', import.meta.url)',
                'new URL(' . $this->json($relativeRoot . '/public/liaison/') . ', import.meta.url)',
                $watch ? 'liaison({ projectDir, watch: ' . $this->json($watch) . ' })' : 'liaison({ projectDir })',
            ],
            $filesystem->readFile($starter . '/vite.config.mts'),
        );

        $files = [
            $this->layout->frontend . '/package.json' => $this->json($manifest) . "\n",
            $this->layout->frontend . '/tsconfig.json' => $this->json($typescript) . "\n",
            $this->layout->frontend . '/vite.config.mts' => $vite,
        ];
        $sources = [...(glob("$starter/*.ts*") ?: []), ...(glob("$starter/components/*") ?: []), "$starter/.gitignore"];
        foreach ($sources as $file) {
            $files[$this->layout->frontend . substr($file, strlen($starter))] ??= $filesystem->readFile($file);
        }
        // The app's own .gitignore then needs no line for the build output.
        $files['public/liaison/.gitignore'] = "*\n!.gitignore\n";

        return [...$files, ...($setup?->files() ?? [])];
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function hasSymlink(string $path): bool
    {
        for ($current = $path; Path::isBasePath($this->projectDir, $current); $current = dirname($current)) {
            if (is_link($current)) {
                return true;
            }
            if ($current === $this->projectDir) {
                break;
            }
        }

        return false;
    }

    private function diff(OutputInterface $output, string $path, string $existing, string $proposed): void
    {
        $old = explode("\n", rtrim($existing, "\n"));
        $new = explode("\n", rtrim($proposed, "\n"));
        $output->writeln([
            "Preserved {$path}; proposed replacement:",
            "--- {$path} (existing)",
            "+++ {$path} (proposed)",
            '@@ -1,' . count($old) . ' +1,' . count($new) . ' @@',
            ...array_map(static fn(string $line): string => '-' . $line, $old),
            ...array_map(static fn(string $line): string => '+' . $line, $new),
        ], OutputInterface::OUTPUT_RAW);
    }
}
