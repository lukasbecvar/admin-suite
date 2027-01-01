<?php

namespace App\Command\User;

use Exception;
use App\Manager\AuthManager;
use App\Manager\UserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Class UserCreateDefaultCommand
 *
 * Command to create default owner account from environment variables
 *
 * @package App\Command\User
 */
#[AsCommand(name: 'app:user:create:default', description: 'Create default owner account from ADMIN_USERNAME and ADMIN_PASSWORD (only if no user exists)')]
class UserCreateDefaultCommand extends Command
{
    private AuthManager $authManager;
    private UserManager $userManager;

    public function __construct(AuthManager $authManager, UserManager $userManager)
    {
        $this->authManager = $authManager;
        $this->userManager = $userManager;
        parent::__construct();
    }

    /**
     * Execute command to create default owner account
     *
     * @param InputInterface $input The input interface
     * @param OutputInterface $output The output interface
     *
     * @return int The command exit code
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // set server headers for cli console
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = 'console';

        // get account credentials from environment
        $username = (string) ($_ENV['ADMIN_USERNAME'] ?? '');
        $password = (string) ($_ENV['ADMIN_PASSWORD'] ?? '');

        // default account is optional
        if ($username === '' && $password === '') {
            $io->writeln('Default account is not configured');
            return Command::SUCCESS;
        }

        try {
            // never change existing accounts
            if (!$this->userManager->isUsersEmpty()) {
                $io->writeln('Default account is not created, users already exist');
                return Command::SUCCESS;
            }

            // validate credentials (same rules as registration form)
            if (strlen($username) < 3 || strlen($username) > 155) {
                $io->error('ADMIN_USERNAME length must be between 3 and 155 characters');
                return Command::FAILURE;
            }
            if (strlen($password) < 8 || strlen($password) > 155) {
                $io->error('ADMIN_PASSWORD length must be between 8 and 155 characters');
                return Command::FAILURE;
            }
            if ($this->authManager->isUsernameBlocked($username)) {
                $io->error('ADMIN_USERNAME: ' . $username . ' is blocked (see blocked-usernames.json)');
                return Command::FAILURE;
            }

            // register user
            $this->authManager->registerUser($username, $password);

            // grant owner role
            $userId = $this->userManager->getUserByUsername($username)?->getId();
            if ($userId === null) {
                $io->error('Default account was not found after registration');
                return Command::FAILURE;
            }
            $this->userManager->updateUserRole($userId, 'OWNER');

            $io->success('Default owner account created: ' . $username);
            return Command::SUCCESS;
        } catch (Exception $e) {
            $io->error('Process error: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
