<?php

declare(strict_types=1);

namespace Basteau\Liaison;

use Basteau\Liaison\Runtime\AssetVersion;
use Basteau\Liaison\Runtime\SsrRenderer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'liaison:doctor', description: 'Check the client manifest and render a probe when SSR is enabled')]
final class DoctorCommand extends Command
{
    public function __construct(
        private readonly AssetVersion $assets,
        private readonly SsrRenderer $renderer,
        private readonly bool $enabled,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('ssr', null, InputOption::VALUE_NONE, 'Probe SSR even when only individual pages use it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->assets->files('')) {
            throw new \RuntimeException('Set liaison.entrypoints_file to the client manifest.');
        }
        $output->writeln('Client manifest contains the liaison entry.');
        if (!$this->enabled && $input->getOption('ssr') !== true) {
            $output->writeln('SSR disabled by default. Use --ssr to probe it.');

            return self::SUCCESS;
        }
        $this->renderer->probe($this->assets->current());
        $output->writeln('SSR rendered the probe with the matching client build.');

        return self::SUCCESS;
    }
}
