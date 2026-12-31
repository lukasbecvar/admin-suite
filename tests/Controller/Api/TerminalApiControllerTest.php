<?php

namespace App\Tests\Controller\Api;

use App\Tests\CustomTestCase;
use App\Controller\Api\TerminalApiController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Class TerminalApiControllerTest
 *
 * Test cases for terminal API controller endpoint
 *
 * @package App\Tests\Controller\Api
 */
#[CoversClass(TerminalApiController::class)]
class TerminalApiControllerTest extends CustomTestCase
{
    private string $csrfToken;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->simulateLogin($this->client);
        $this->csrfToken = $this->getCsrfToken($this->client);
    }

    /**
     * Protected terminal endpoints data provider
     *
     * @return array<string, array<int, string>> The endpoint paths
     */
    public static function provideProtectedEndpoints(): array
    {
        return [
            'execute' => ['/api/system/terminal'],
            'job start' => ['/api/system/terminal/job'],
            'job stop' => ['/api/system/terminal/job/stop'],
            'job input' => ['/api/system/terminal/job/input']
        ];
    }

    /**
     * Test terminal endpoints reject requests without CSRF token
     *
     * @param string $endpoint The endpoint path
     *
     * @return void
     */
    #[DataProvider('provideProtectedEndpoints')]
    public function testTerminalEndpointsRejectRequestWithoutCsrfToken(string $endpoint): void
    {
        $this->client->request('POST', $endpoint, [
            'command' => 'get_current_path_1181517815187484'
        ]);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertStringContainsString('invalid csrf token', (string) $this->client->getResponse()->getContent());
    }

    /**
     * Test terminal endpoint is accessible with API key without CSRF token
     *
     * @return void
     */
    public function testExecuteTerminalCommandWithApiKeyWithoutCsrfToken(): void
    {
        $this->client->request('POST', '/api/system/terminal', server: [
            'HTTP_API_KEY' => 'test-api-key'
        ]);

        // assert response
        $this->assertSame('Error: command is not set', $this->client->getResponse()->getContent());
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test execute terminal with empty command
     *
     * @return void
     */
    public function testExecuteTerminalCommandWithEmptyCommand(): void
    {
        $this->client->request('POST', '/api/system/terminal', [
            'csrf_token' => $this->csrfToken
        ]);

        /** @var array<mixed> $response */
        $response = $this->client->getResponse()->getContent();

        // check if response content is empty
        if (!$response) {
            $this->fail('Response content is empty');
        }

        // assert response
        $this->assertSame('Error: command is not set', $response);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test execute terminal command with not allowed command
     *
     * @return void
     */
    public function testExecuteTerminalCommandWhenCommandIsNotAllowed(): void
    {
        $this->client->request('POST', '/api/system/terminal', [
            'csrf_token' => $this->csrfToken,
            'command' => 'htop'
        ]);

        /** @var array<mixed> $response */
        $response = $this->client->getResponse()->getContent();

        // check if response content is empty
        if (!$response) {
            $this->fail('Response content is empty');
        }

        // assert response
        $this->assertSame('Command: htop is not allowed', $response);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test execute terminal command with response is success
     *
     * @return void
     */
    public function testExecuteTerminalCommandSuccessfully(): void
    {
        $this->client->request('POST', '/api/system/terminal', [
            'csrf_token' => $this->csrfToken,
            'command' => 'ls'
        ]);

        /** @var array<mixed> $response */
        $response = $this->client->getResponse()->getContent();

        // check if response content is empty
        if (!$response) {
            $this->fail('Response content is empty');
        }

        // assert response
        $this->assertNotSame('Error: command is not set', $response);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test execute terminal command to get current path
     *
     * @return void
     */
    public function testExecuteTerminalCommandToGetCurrentPath(): void
    {
        $this->client->request('POST', '/api/system/terminal', [
            'csrf_token' => $this->csrfToken,
            'command' => 'get_current_path_1181517815187484'
        ]);

        /** @var array<mixed> $response */
        $response = $this->client->getResponse()->getContent();

        // check if response content is empty
        if (!$response) {
            $this->fail('Response content is empty');
        }

        // assert response
        $this->assertNotEmpty($response);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test execute terminal command to change to non-existent directory
     *
     * @return void
     */
    public function testExecuteTerminalCommandToChangeToNonExistentDirectory(): void
    {
        $this->client->request('POST', '/api/system/terminal', [
            'csrf_token' => $this->csrfToken,
            'command' => 'cd /non_existent_directory'
        ]);

        // get response data
        $response = $this->client->getResponse()->getContent();

        // check if response content is empty
        if (!$response) {
            $this->fail('Response content is empty');
        }

        // assert response
        $this->assertStringContainsString('Error: directory', $response);
        $this->assertStringContainsString('not found', $response);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test execute terminal command with invalid method
     *
     * @return void
     */
    public function testExecuteTerminalCommandWithInvalidMethod(): void
    {
        $this->client->request('GET', '/api/system/terminal');

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    /**
     * Test start background job with empty command
     *
     * @return void
     */
    public function testStartTerminalJobWithEmptyCommand(): void
    {
        $this->client->request('POST', '/api/system/terminal/job', [
            'csrf_token' => $this->csrfToken
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertSame('error', $response['status']);
        $this->assertSame('Error: command is not set', $response['message']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * Test start background job with blocked command
     *
     * @return void
     */
    public function testStartTerminalJobWithBlockedCommand(): void
    {
        $this->client->request('POST', '/api/system/terminal/job', [
            'csrf_token' => $this->csrfToken,
            'command' => 'htop'
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertSame('blocked', $response['status']);
        $this->assertStringContainsString('htop', $response['message']);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test start background job returns JSON payload even when execution fails
     *
     * @return void
     */
    public function testStartTerminalJobReturnsJsonPayload(): void
    {
        $this->client->request('POST', '/api/system/terminal/job', [
            'csrf_token' => $this->csrfToken,
            'command' => 'echo async-test'
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertArrayHasKey('status', $response);
        if ($response['status'] === 'running') {
            $this->assertArrayHasKey('jobId', $response);
        } else {
            $this->assertArrayHasKey('message', $response);
        }
    }

    /**
     * Test polling background job status for unknown job identifier
     *
     * @return void
     */
    public function testGetTerminalJobStatusWithInvalidIdentifier(): void
    {
        $this->client->request('GET', '/api/system/terminal/job', [
            'jobId' => 'invalid-job-id'
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertSame('error', $response['status']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * Test stopping non-existing background job responds gracefully
     *
     * @return void
     */
    public function testStopTerminalJobForUnknownProcess(): void
    {
        $this->client->request('POST', '/api/system/terminal/job/stop', [
            'csrf_token' => $this->csrfToken,
            'jobId' => 'invalid-job-id'
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertSame('stopped', $response['status']);
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test sending input without payload fails
     *
     * @return void
     */
    public function testSendTerminalJobInputWithoutPayload(): void
    {
        $this->client->request('POST', '/api/system/terminal/job/input', [
            'csrf_token' => $this->csrfToken,
            'jobId' => 'example'
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertSame('error', $response['status']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * Test sending input for unknown job returns error response
     *
     * @return void
     */
    public function testSendTerminalJobInputForUnknownJob(): void
    {
        $this->client->request('POST', '/api/system/terminal/job/input', [
            'csrf_token' => $this->csrfToken,
            'jobId' => 'example',
            'input' => 'y'
        ]);

        /** @var array<mixed> $response */
        $response = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertSame('error', $response['status']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }
}
