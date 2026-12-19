<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\AppUser;
use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates an account from the command line.
 *
 * The first administrator has to come from somewhere, and it is not going to be
 * a registration form: nothing in the application can grant `ROLE_ADMIN`, on
 * purpose. Also how a moderator is appointed.
 *
 * The password is asked for rather than passed as an argument — an argument
 * would sit in the shell history and in the process list.
 */
#[AsCommand(name: 'app:user:create', description: 'Create an account, optionally with moderator or administrator rights')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppUserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED)
            ->addArgument('name', InputArgument::REQUIRED, 'Display name, shown beside every edit')
            ->addOption('role', null, InputOption::VALUE_REQUIRED|InputOption::VALUE_IS_ARRAY, 'ROLE_MODERATOR, ROLE_ADMIN')
            ->addOption('unverified', null, InputOption::VALUE_NONE, 'Leave the address unconfirmed, so the account cannot edit yet');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = (string) $input->getArgument('email');

        if (null !== $this->users->findOneByEmail($email)) {
            $io->error(\sprintf('%s already has an account.', $email));

            return Command::FAILURE;
        }

        $question = (new Question('Password: '))->setHidden(true)->setHiddenFallback(false);
        $password = (string) $io->askQuestion($question);

        if (mb_strlen($password) < 12) {
            $io->error('Twelve characters at least — the same rule the form applies.');

            return Command::FAILURE;
        }

        /** @var list<string> $roles */
        $roles = $input->getOption('role');

        $user = (new AppUser())
            ->setEmail($email)
            ->setDisplayName((string) $input->getArgument('name'))
            ->setRoles($roles);

        $user->setPassword($this->hasher->hashPassword($user, $password));

        if (!$input->getOption('unverified')) {
            $user->completeVerification();
        }

        $this->em->persist($user);
        $this->em->flush();

        $io->success(\sprintf('%s created with %s.', $email, implode(', ', $user->getRoles())));

        return Command::SUCCESS;
    }
}
