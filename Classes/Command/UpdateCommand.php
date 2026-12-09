<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Werkraum\Abuseip\Service\AbuseipBackend;

#[AsCommand(name: 'abuseip:update', description: 'Download the abuse IP list and load it into the cache')]
final class UpdateCommand extends Command
{
    public function __construct(private readonly AbuseipBackend $backend)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $count = $this->backend->updateFromRemoteSource();
            $this->backend->update();
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $output->writeln(sprintf('Updated the abuse IP list: %d addresses.', $count));
        return Command::SUCCESS;
    }
}
