<?php
namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-user',
    description: 'Create a new user with a hashed password'
)]
class CreateUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email of the new user')
            ->addArgument('username', InputArgument::REQUIRED, 'Username (must be unique)')
            ->addArgument('password', InputArgument::REQUIRED, 'Plain password (will be hashed)')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Give ROLE_ADMIN in addition to ROLE_USER');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = (string) $input->getArgument('email');
        $username = (string) $input->getArgument('username');
        $plainPassword = (string) $input->getArgument('password');
        $isAdmin = (bool) $input->getOption('admin');

        // Basic validations (quick feedback before DB/unique checks)
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Invalid email format.');
            return Command::INVALID;
        }
        if (strlen($username) < 3) {
            $io->error('Username must be at least 3 characters.');
            return Command::INVALID;
        }
        if (strlen($plainPassword) < 6) {
            $io->error('Password must be at least 6 characters.');
            return Command::INVALID;
        }

        // Uniqueness checks
        if ($this->users->findOneBy(['email' => $email])) {
            $io->error(sprintf('A user with email "%s" already exists.', $email));
            return Command::FAILURE;
        }
        if ($this->users->findOneBy(['username' => $username])) {
            $io->error(sprintf('A user with username "%s" already exists.', $username));
            return Command::FAILURE;
        }

        // Create and hash
        $user = new User();
        $user->setEmail($email);
        $user->setUsername($username);

        $roles = ['ROLE_USER'];
        if ($isAdmin) {
            $roles[] = 'ROLE_ADMIN';
        }
        $user->setRoles($roles);

        $hashed = $this->passwordHasher->hashPassword($user, $plainPassword);
        $user->setPassword($hashed);

        try {
            $this->em->persist($user);
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            // In case DB constraints race us
            $io->error('User already exists (unique constraint violation).');
            return Command::FAILURE;
        }

        $io->success(sprintf(
            'User created: email=%s, username=%s, roles=%s',
            $email,
            $username,
            implode(',', $roles)
        ));

        return Command::SUCCESS;
    }
}
