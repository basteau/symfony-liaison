<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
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
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if ($input->getArgument('framework') === null) {
            $input->setArgument('framework', (new SymfonyStyle($input, $output))->choice(
                'Which frontend framework do you use?',
                self::FRAMEWORKS,
            ));
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $framework = $input->getArgument('framework');
        if (!is_string($framework) || !in_array($framework, self::FRAMEWORKS, true)) {
            $output->writeln('Choose one framework: ' . implode(', ', self::FRAMEWORKS) . '.');

            return self::INVALID;
        }

        foreach (['js', 'mjs', 'ts', 'cjs', 'cts'] as $extension) {
            $relative = $this->layout->frontend . '/vite.config.' . $extension;
            $path = $this->projectDir . '/' . $relative;
            if (file_exists($path) || is_link($path)) {
                $output->writeln([
                    "Found {$relative}. Refusing to add a competing vite.config.mts. No files were written.",
                    'Choose a separate liaison.frontend_dir or integrate Liaison into your existing Vite config.',
                ], OutputInterface::OUTPUT_RAW);

                return self::FAILURE;
            }
        }

        $conflicts = 0;
        foreach ($this->scaffold($framework) as $relative => $contents) {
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
        } else {
            $output->writeln('Liaison frontend is ready. Existing files were not changed.');
        }
        $frontend = escapeshellarg($this->layout->frontend);
        $output->writeln([
            "pnpm --dir {$frontend} install",
            "pnpm --dir {$frontend} run dev",
            "pnpm --dir {$frontend} run build",
            "Optional SSR, after the client build: pnpm --dir {$frontend} run build:ssr",
            'Keep PHP template overrides in liaison.template; add custom Twig roots to the Vite liaison({ watch: [...] }) option.',
            'No Symfony configuration, routes, controllers, public assets or lockfiles were changed.',
        ], OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }

    /** @return array<string, string> */
    private function scaffold(string $framework): array
    {
        $filesystem = new Filesystem();
        $source = dirname(__DIR__, 2) . '/frontend';
        $starter = "$source/$framework";
        /** @var non-empty-list<string> $about Every starter ships one example page. */
        $about = glob("$starter/pages/About.*");
        $page = basename($about[0]);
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
            $typescript['include'][] = $relative . '/**/*.' . pathinfo($page, PATHINFO_EXTENSION);
        }
        $typescript['include'] = array_values(array_unique($typescript['include']));

        $watch = array_values(array_unique([
            'src',
            'config',
            'templates',
            'translations',
            'modules',
            'composer.json',
            'composer.lock',
            'phpstan.neon',
            'phpstan.neon.dist',
            'bin/console',
            Path::makeRelative(dirname(__DIR__, 2), $this->projectDir),
            ...$this->layout->pages,
            ...$this->layout->dtos,
            ...$this->layout->analysis,
        ]));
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
                'liaison({ projectDir, watch: ' . $this->json($watch) . ' })',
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
        // Never invent a module name for a wildcard page root.
        $roots = array_filter($this->layout->pages, static fn(string $dir): bool => !str_contains($dir, '*'));
        if ($roots !== []) {
            $files[reset($roots) . "/$page"] = $filesystem->readFile($about[0]);
        }

        return $files;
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
