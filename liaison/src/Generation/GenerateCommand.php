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
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactoryInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

#[AsCommand(name: 'liaison:generate', description: 'Generate Vue types and bindings from Symfony routes and DTOs')]
final class GenerateCommand extends Command
{
    public function __construct(
        private readonly RouterInterface $router,
        private readonly string $projectDir,
        private readonly string $defaultLocale,
        private readonly ProjectLayout $layout,
        private readonly ClassMetadataFactoryInterface $metadata,
        private readonly ?NameConverterInterface $names = null,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $generator = new ContractGenerator($this->layout, $this->projectDir, $this->metadata, $this->names);
        try {
            $files = $generator->generate($this->router->getRouteCollection(), defaultLocale: $this->defaultLocale);
        } catch (LogicException $error) {
            if ($output->isVerbose()) {
                throw $error;
            }
            // The message says what to change. Vite also shows it in the browser.
            $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $errors->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);

            return self::FAILURE;
        }
        foreach ($generator->diagnostics as $diagnostic) {
            $output->writeln($diagnostic, OutputInterface::OUTPUT_RAW);
        }
        GeneratedFiles::write($this->projectDir . '/' . $this->layout->generated, $files);

        $output->writeln("Generated Liaison contracts in {$this->layout->generated}/.");

        return self::SUCCESS;
    }
}
