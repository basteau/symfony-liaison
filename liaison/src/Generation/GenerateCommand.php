<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\UX\Translator\MessageParameters\Extractor\IntlMessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Extractor\MessageParametersExtractor;
use Symfony\UX\Translator\MessageParameters\Printer\TypeScriptMessageParametersPrinter;
use Symfony\UX\Translator\TranslationsDumper;

#[AsCommand(name: 'liaison:generate', description: 'Generate Vue types and bindings from Symfony routes and DTOs')]
final class GenerateCommand extends Command
{
    /** @param list<string> $locales */
    public function __construct(
        private readonly RouterInterface $router,
        private readonly string $projectDir,
        private readonly string $defaultLocale,
        private readonly ProjectLayout $layout,
        private readonly ContractGenerator $generator,
        private readonly array $locales = [],
        private readonly ?TranslatorBagInterface $translator = null,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $files = $this->generator->generate($this->router->getRouteCollection(), $this->defaultLocale);
            $files += $this->catalogues();
            GeneratedFiles::write($this->projectDir . '/' . $this->layout->generated, $files);
        } catch (LogicException $error) {
            if ($output->isVerbose()) {
                throw $error;
            }
            // The message says what to change. Vite also shows it in the browser.
            $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $errors->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);

            return self::FAILURE;
        }
        foreach ($this->generator->diagnostics as $diagnostic) {
            $output->writeln($diagnostic, OutputInterface::OUTPUT_RAW);
        }

        $output->writeln("Generated Liaison contracts in {$this->layout->generated}/.");

        return self::SUCCESS;
    }

    /** @return array<string, string> */
    private function catalogues(): array
    {
        $translations = $this->layout->translations;
        if ($translations === null) {
            return [];
        }
        if (!$this->translator) {
            throw new LogicException('Enable framework.translator before exporting translations.');
        }
        $filesystem = new Filesystem();
        $exporter = new TranslationExporter(
            new TranslationsDumper(
                new MessageParametersExtractor(),
                new IntlMessageParametersExtractor(),
                new TypeScriptMessageParametersPrinter(),
                $filesystem,
            ),
        );
        $directory = sys_get_temp_dir() . '/liaison-' . bin2hex(random_bytes(12));
        try {
            $exporter->dump(
                array_map($this->translator->getCatalogue(...), $this->locales ?: [$this->defaultLocale]),
                $directory,
                $translations['domains'],
                $translations['keys_patterns'],
                $this->defaultLocale,
            );
            $files = [];
            foreach ((new Finder())->files()->in($directory) as $file) {
                $files['translations/' . str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
            }
            return $files;
        } finally {
            $filesystem->remove($directory);
        }
    }
}
