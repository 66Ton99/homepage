<?php

declare(strict_types=1);

namespace App\Command;

use App\Import\FixtureImporter;
use App\Import\ImportException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Loads seed vehicles from their fixture files.
 *
 * Idempotent: a second run on unchanged fixtures appends no revision and
 * leaves the database as it was. A value that does not fit its attribute's
 * data type stops the whole import, so no half-written vehicle survives.
 */
#[AsCommand(
    name: 'app:import:fixture',
    description: 'Import a vehicle from a declarative fixture file',
)]
final class ImportFixtureCommand extends Command
{
    public function __construct(
        private readonly FixtureImporter $importer,
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'file',
            InputArgument::IS_ARRAY,
            'Fixture files to import; defaults to every file in fixtures/',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<string> $files */
        $files = $input->getArgument('file');
        if ([] === $files) {
            $files = glob($this->projectDir.'/fixtures/*.yaml') ?: [];
        }

        if ([] === $files) {
            $io->warning('No fixtures to import.');

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($files as $file) {
            try {
                $result = $this->importer->importFile($file);
            } catch (ImportException $e) {
                $io->error($e->getMessage());

                return Command::FAILURE;
            }

            $rows[] = [
                basename($file),
                $result['vehicle']->getPath(),
                $result['values'],
                null === $result['revision'] ? 'unchanged' : 'revision '.$result['revision']->getId(),
            ];
        }

        $io->table(['Fixture', 'Vehicle', 'Values', 'Result'], $rows);

        return Command::SUCCESS;
    }
}
