<?php

declare(strict_types=1);

namespace App\Command;

use App\Spec\RegistrySynchroniser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:registry:sync',
    description: 'Bring the stored attribute registry into line with the definition in code',
)]
final class SyncRegistryCommand extends Command
{
    public function __construct(private readonly RegistrySynchroniser $synchroniser)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $result = $this->synchroniser->synchronise();

        $io->success(\sprintf(
            '%d groups, %d attributes added, %d refreshed.',
            $result['groups'],
            $result['attributes'],
            $result['updated'],
        ));

        return Command::SUCCESS;
    }
}
