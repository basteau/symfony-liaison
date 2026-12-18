<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Kuleuven\Liaison\ProjectLayout;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

#[AsCommand(name: 'liaison:generate', description: 'Generate Vue types and bindings from Symfony routes and DTOs')]
final class GenerateCommand extends Command
{
    public function __construct(
        private readonly RouterInterface $router,
        private readonly string $projectDir,
        private readonly string $defaultLocale = 'en',
        private readonly ProjectLayout $layout = new ProjectLayout(),
        private readonly ?NameConverterInterface $names = null,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $generator = new ContractGenerator($this->layout, $this->projectDir, $this->names);
        $files = $generator->generate($this->router->getRouteCollection(), defaultLocale: $this->defaultLocale);
        foreach ($generator->diagnostics as $diagnostic) {
            $output->writeln($diagnostic, OutputInterface::OUTPUT_RAW);
        }
        (new GeneratedFiles())->write(
            (realpath($this->projectDir) ?: $this->projectDir) . '/' . $this->layout->generated,
            $files,
        );

        $output->writeln("Generated Liaison contracts in {$this->layout->generated}/.");

        return self::SUCCESS;
    }
}
