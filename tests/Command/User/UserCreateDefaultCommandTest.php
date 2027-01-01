<?php

namespace App\Tests\Command\User;

use Exception;
use App\Entity\User;
use App\Manager\AuthManager;
use App\Manager\UserManager;
use PHPUnit\Framework\TestCase;
use App\Command\User\UserCreateDefaultCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Class UserCreateDefaultCommandTest
 *
 * Test cases for execute create default account command
 *
 * @package App\Tests\Command\User
 */
#[CoversClass(UserCreateDefaultCommand::class)]
class UserCreateDefaultCommandTest extends TestCase
{
    private CommandTester $commandTester;
    private AuthManager & MockObject $authManager;
    private UserManager & MockObject $userManager;

    protected function setUp(): void
    {
        // mock dependencies
        $this->authManager = $this->createMock(AuthManager::class);
        $this->userManager = $this->createMock(UserManager::class);

        // initialize the command
        $this->commandTester = new CommandTester(new UserCreateDefaultCommand($this->authManager, $this->userManager));
    }

    protected function tearDown(): void
    {
        unset($_ENV['ADMIN_USERNAME'], $_ENV['ADMIN_PASSWORD']);
    }

    /**
     * Test account is not created when it is not configured
     *
     * @return void
     */
    public function testExecuteCommandWithoutConfiguredAccount(): void
    {
        $_ENV['ADMIN_USERNAME'] = '';
        $this->authManager->expects($this->never())->method('registerUser');

        $this->assertSame(Command::SUCCESS, $this->commandTester->execute([]));
    }

    /**
     * Test existing accounts are never changed
     *
     * @return void
     */
    public function testExecuteCommandWhenUsersExist(): void
    {
        $_ENV['ADMIN_USERNAME'] = 'owner';
        $_ENV['ADMIN_PASSWORD'] = 'strong-password';
        $this->userManager->method('isUsersEmpty')->willReturn(false);
        $this->authManager->expects($this->never())->method('registerUser');
        $this->userManager->expects($this->never())->method('updateUserRole');

        $this->assertSame(Command::SUCCESS, $this->commandTester->execute([]));
        $this->assertStringContainsString('users already exist', $this->commandTester->getDisplay());
    }

    /**
     * Test account is not created with invalid credentials
     *
     * @param string $username The configured username
     * @param string $password The configured password
     * @param string $message The expected error message
     *
     * @return void
     */
    #[DataProvider('invalidCredentialsProvider')]
    public function testExecuteCommandWithInvalidCredentials(string $username, string $password, string $message): void
    {
        $_ENV['ADMIN_USERNAME'] = $username;
        $_ENV['ADMIN_PASSWORD'] = $password;
        $this->userManager->method('isUsersEmpty')->willReturn(true);
        $this->authManager->method('isUsernameBlocked')->willReturnCallback(fn(string $name): bool => $name === 'blocked');
        $this->authManager->expects($this->never())->method('registerUser');

        $this->assertSame(Command::FAILURE, $this->commandTester->execute([]));
        $this->assertStringContainsString($message, $this->commandTester->getDisplay());
    }

    /**
     * Provide invalid credentials
     *
     * @return array<string,array{string,string,string}>
     */
    public static function invalidCredentialsProvider(): array
    {
        return [
            'missing username' => ['', 'strong-password', 'ADMIN_USERNAME length'],
            'missing password' => ['owner', '', 'ADMIN_PASSWORD length'],
            'short password' => ['owner', 'short', 'ADMIN_PASSWORD length'],
            'blocked username' => ['blocked', 'strong-password', 'is blocked']
        ];
    }

    /**
     * Test account is created with owner role
     *
     * @return void
     */
    public function testExecuteCommandCreatesOwnerAccount(): void
    {
        $_ENV['ADMIN_USERNAME'] = 'owner';
        $_ENV['ADMIN_PASSWORD'] = 'strong-password';
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(1);
        $this->userManager->method('isUsersEmpty')->willReturn(true);
        $this->userManager->method('getUserByUsername')->willReturn($user);

        // expect account registration
        $this->authManager->expects($this->once())->method('registerUser')->with('owner', 'strong-password');
        $this->userManager->expects($this->once())->method('updateUserRole')->with(1, 'OWNER');

        $this->assertSame(Command::SUCCESS, $this->commandTester->execute([]));
        $this->assertStringNotContainsString('strong-password', $this->commandTester->getDisplay());
    }

    /**
     * Test registration error
     *
     * @return void
     */
    public function testExecuteCommandWithRegistrationError(): void
    {
        $_ENV['ADMIN_USERNAME'] = 'owner';
        $_ENV['ADMIN_PASSWORD'] = 'strong-password';
        $this->userManager->method('isUsersEmpty')->willReturn(true);
        $this->authManager->method('registerUser')->willThrowException(new Exception('test error'));

        $this->assertSame(Command::FAILURE, $this->commandTester->execute([]));
        $this->assertStringContainsString('test error', $this->commandTester->getDisplay());
    }
}
