<?php

declare(strict_types=1);

namespace Kuleuven\Liaison\Generation;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Routing\RouterInterface;

#[AsCommand(name: 'liaison:generate', description: 'Generate Vue types and bindings from Symfony routes and DTOs')]
final class GenerateCommand extends Command
{
    public function __construct(
        private readonly RouterInterface $router,
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $files = (new ContractGenerator())->generate(
            $this->router->getRouteCollection(),
            $this->projectDir . '/src/Dto/Frontend',
        );
        $filesystem = new Filesystem();
        foreach ($files as $name => $source) {
            $file = $this->projectDir . '/frontend/generated/' . $name;
            if (!is_file($file) || file_get_contents($file) !== $source) {
                $filesystem->dumpFile($file, $source);
            }
        }

        $output->writeln('Generated Liaison contracts in frontend/generated/.');

        return self::SUCCESS;
    }
}
