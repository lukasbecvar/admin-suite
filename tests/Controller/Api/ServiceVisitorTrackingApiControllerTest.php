<?php

namespace App\Tests\Controller\Api;

use App\Tests\CustomTestCase;
use App\Util\VisitorInfoUtil;
use App\Manager\MetricsManager;
use App\Manager\ServiceManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Controller\Api\ServiceVisitorTrackingApiController;

/**
 * Class ServiceVisitorTrackingApiControllerTest
 *
 * Test cases for service visitor tracking api controller
 *
 * @package App\Tests\Controller\Api
 */
#[CoversClass(ServiceVisitorTrackingApiController::class)]
class ServiceVisitorTrackingApiControllerTest extends CustomTestCase
{
    private KernelBrowser $client;
    private MockObject $serviceManagerMock;
    private MockObject $metricsManagerMock;
    private MockObject $visitorInfoUtilMock;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        // mock dependencies
        $this->serviceManagerMock = $this->createMock(ServiceManager::class);
        $this->metricsManagerMock = $this->createMock(MetricsManager::class);
        $this->visitorInfoUtilMock = $this->createMock(VisitorInfoUtil::class);

        // set mocks in container
        self::getContainer()->set(ServiceManager::class, $this->serviceManagerMock);
        self::getContainer()->set(MetricsManager::class, $this->metricsManagerMock);
        self::getContainer()->set(VisitorInfoUtil::class, $this->visitorInfoUtilMock);
    }

    /**
     * Test visitor tracking with wrong request method
     *
     * @return void
     */
    public function testVisitorTrackingWithWrongMethod(): void
    {
        $this->client->request('GET', '/api/monitoring/visitor/tracking');

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    /**
     * Test visitor tracking when service_name parameter is not set
     *
     * @return void
     */
    public function testVisitorTrackingWithoutServiceName(): void
    {
        $this->client->request('POST', '/api/monitoring/visitor/tracking');

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('error', $responseData['status']);
        $this->assertStringContainsString('Parameter "service_name" is required', $responseData['message']);
    }

    /**
     * Test visitor tracking when service_name parameter is not string
     *
     * @return void
     */
    public function testVisitorTrackingWithNonStringServiceName(): void
    {
        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json'
        ], json_encode(['service_name' => ['test-service']]) ?: null);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * Test visitor tracking when service is not found
     *
     * @return void
     */
    public function testVisitorTrackingWithServiceNotFound(): void
    {
        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn(['some-other-service' => []]);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json'
        ], json_encode([
            'service_name' => 'test-service'
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertSame('error', $responseData['status']);
        $this->assertStringContainsString('Service not found', $responseData['message']);
    }

    /**
     * Test visitor tracking when service is not http type
     *
     * @return void
     */
    public function testVisitorTrackingWithWrongServiceType(): void
    {
        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn(['test-service' => ['type' => 'tcp']]);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json'
        ], json_encode([
            'service_name' => 'test-service'
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('error', $responseData['status']);
        $this->assertStringContainsString('Service is not web http type', $responseData['message']);
    }

    /**
     * Test visitor tracking when service is unknown
     *
     * @return void
     */
    public function testVisitorTrackingWithUnknownService(): void
    {
        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn(['some-other-service' => []]);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json'
        ], json_encode([
            'service_name' => 'unknown-service-name'
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertSame('error', $responseData['status']);
        $this->assertStringContainsString('Service not found', $responseData['message']);
    }

    /**
     * Test visitor tracking when request origin is not valid
     *
     * @return void
     */
    public function testVisitorTrackingWithInvalidRequestOrigin(): void
    {
        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn(['test-service' => ['type' => 'http', 'url' => 'http://allowed-domain.com']]);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'http://test.xyz'
        ], json_encode([
            'service_name' => 'test-service'
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertSame('error', $responseData['status']);
        $this->assertStringContainsString('Request origin is not allowed', $responseData['message']);
    }

    /**
     * Test visitor tracking when ip is not detected
     *
     * @return void
     */
    public function testVisitorTrackingWithIpNotDetected(): void
    {
        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn([
            'test-service' => [
                'type' => 'http',
                'url' => 'http://test.xyz'
            ]
        ]);

        // simulate ip detection failure
        $this->visitorInfoUtilMock->method('getIP')->willReturn(null);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'http://test.xyz'
        ], json_encode([
            'service_name' => 'test-service'
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('error', $responseData['status']);
        $this->assertStringContainsString('Visitor ip cannot be detected', $responseData['message']);
    }

    /**
     * Test visitor tracking for the first visit (register)
     *
     * @return void
     */
    public function testVisitorTrackingFirstVisit(): void
    {
        // testing data
        $serviceName = 'test-service';
        $ipAddress = '127.0.0.1';
        $userAgent = 'Test Agent';
        $referer = 'http://test-referer.com';

        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn([
            $serviceName => [
                'type' => 'http',
                'url' => 'http://test.xyz'
            ]
        ]);

        // mock visitor info
        $this->visitorInfoUtilMock->method('getIP')->willReturn($ipAddress);
        $this->visitorInfoUtilMock->method('getUserAgent')->willReturn($userAgent);
        $this->metricsManagerMock->method('checkIfVisitorAlreadyRegistered')->willReturn(false);
        $this->visitorInfoUtilMock->method('getIpInfo')->willReturn((object)['status' => 'success', 'countryCode' => 'TS', 'city' => 'Testville']);

        // expect visitor registration call
        $this->metricsManagerMock->expects($this->once())->method('registerServiceVisitor')
            ->with($serviceName, $ipAddress, 'TS/Testville', $referer, $userAgent);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'http://test.xyz'
        ], json_encode([
            'service_name' => $serviceName,
            'referer' => $referer
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSame('success', $responseData['status']);
        $this->assertStringContainsString('Visitor registered', $responseData['message']);
    }

    /**
     * Test visitor tracking for a return visit (update)
     *
     * @return void
     */
    public function testVisitorTrackingReturnVisit(): void
    {
        // testing data
        $serviceName = 'test-service';
        $ipAddress = '127.0.0.1';
        $userAgent = 'Test Agent';
        $referer = 'http://test-referer.com';

        // mock service list
        $this->serviceManagerMock->method('getServicesList')->willReturn([
            $serviceName => [
                'type' => 'http',
                'url' => 'http://test.xyz'
            ]
        ]);

        // mock visitor info
        $this->visitorInfoUtilMock->method('getIP')->willReturn($ipAddress);
        $this->visitorInfoUtilMock->method('getUserAgent')->willReturn($userAgent);
        $this->metricsManagerMock->method('checkIfVisitorAlreadyRegistered')->willReturn(true);

        // expect visitor data update calls
        $this->metricsManagerMock->expects($this->once())->method('updateServiceVisitorLastVisitTime')->with($ipAddress, $serviceName);
        $this->metricsManagerMock->expects($this->once())->method('updateServiceVisitorUserAgent')->with($ipAddress, $serviceName, $userAgent);
        $this->metricsManagerMock->expects($this->once())->method('updateServiceVisitorReferer')->with($ipAddress, $serviceName, $referer);

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'http://test.xyz'
        ], json_encode([
            'service_name' => $serviceName,
            'referer' => $referer
        ]) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSame('success', $responseData['status']);
        $this->assertStringContainsString('Visitor data updated', $responseData['message']);
    }

    /**
     * Request origins data provider
     *
     * @return array<string, array{string, string, int}> The service url, request origin and expected status code
     */
    public static function provideOrigins(): array
    {
        return [
            'exact match' => ['https://test.xyz', 'https://test.xyz', Response::HTTP_OK],
            'service url with path' => ['https://test.xyz/app', 'https://test.xyz', Response::HTTP_OK],
            'explicit default port' => ['https://test.xyz:443', 'https://test.xyz', Response::HTTP_OK],
            'substring' => ['https://test.xyz', 'h', Response::HTTP_FORBIDDEN],
            'host prefix' => ['https://test.xyz', 'https://test', Response::HTTP_FORBIDDEN],
            'different scheme' => ['https://test.xyz', 'http://test.xyz', Response::HTTP_FORBIDDEN],
            'different port' => ['https://test.xyz', 'https://test.xyz:8443', Response::HTTP_FORBIDDEN],
            'null origin' => ['https://test.xyz', 'null', Response::HTTP_FORBIDDEN]
        ];
    }

    /**
     * Test visitor tracking request origin validation
     *
     * @param string $serviceUrl The configured service url
     * @param string $origin The request origin
     * @param int $expectedStatus The expected response status code
     *
     * @return void
     */
    #[DataProvider('provideOrigins')]
    public function testVisitorTrackingOriginValidation(string $serviceUrl, string $origin, int $expectedStatus): void
    {
        $this->serviceManagerMock->method('getServicesList')->willReturn(['test-service' => ['type' => 'http', 'url' => $serviceUrl]]);
        $this->visitorInfoUtilMock->method('getIP')->willReturn('127.0.0.1');

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => $origin
        ], json_encode(['service_name' => 'test-service']) ?: null);

        // assert response
        $this->assertResponseStatusCodeSame($expectedStatus);
    }

    /**
     * Invalid referers data provider
     *
     * @return array<string, array<int, mixed>> The invalid referer values
     */
    public static function provideInvalidReferers(): array
    {
        return [
            'html' => ['<img src=x onerror=alert(1)>'],
            'javascript url' => ['javascript:alert(1)//https://test.xyz'],
            'non-string value' => [['https://test.xyz']],
            'too long url' => ['https://test.xyz/' . str_repeat('a', 255)]
        ];
    }

    /**
     * Test visitor tracking stores invalid referer as unknown
     *
     * @param mixed $referer The referer value
     *
     * @return void
     */
    #[DataProvider('provideInvalidReferers')]
    public function testVisitorTrackingWithInvalidReferer(mixed $referer): void
    {
        $this->serviceManagerMock->method('getServicesList')->willReturn(['test-service' => ['type' => 'http', 'url' => 'https://test.xyz']]);
        $this->visitorInfoUtilMock->method('getIP')->willReturn('127.0.0.1');
        $this->visitorInfoUtilMock->method('getUserAgent')->willReturn('Test Agent');

        // expect referer replaced with unknown value
        $this->metricsManagerMock->expects($this->once())->method('registerServiceVisitor')
            ->with('test-service', '127.0.0.1', 'Unknown', 'Unknown', 'Test Agent');

        $this->client->request('POST', '/api/monitoring/visitor/tracking', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => 'https://test.xyz'
        ], json_encode(['service_name' => 'test-service', 'referer' => $referer]) ?: null);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }
}
