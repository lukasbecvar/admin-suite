<?php

namespace App\Tests\Controller\Component;

use DateTimeImmutable;
use App\Entity\ServiceVisitor;
use App\Manager\ServiceManager;
use App\Tests\CustomTestCase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Controller\Component\MonitoringManagerController;

/**
 * Class MonitoringManagerControllerTest
 *
 * Test cases for monitoring dashboard component
 *
 * @package App\Tests\Controller\Component
 */
#[CoversClass(MonitoringManagerController::class)]
class MonitoringManagerControllerTest extends CustomTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        // simulate user authentication
        $this->simulateLogin($this->client);
    }

    /**
     * Test load monitoring dashboard page
     *
     * @return void
     */
    public function testLoadMonitoringManagerPage(): void
    {
        $crawler = $this->client->request('GET', '/manager/monitoring');

        // assert response
        $this->assertSelectorTextContains('title', 'Admin suite');
        $this->assertAnySelectorTextContains('p', 'Service monitoring and status');
        $this->assertSelectorTextContains('body', 'Monitoring');
        $this->assertSelectorExists('a[title="Back to dashboard"]');
        $this->assertSelectorExists('a[title="Database status"]');
        $this->assertSelectorExists('a[title="Metrics dashboard"]');
        $this->assertSelectorExists('a[title="Services config"]');
        $this->assertSelectorTextContains('body', 'Internal Services');
        $this->assertSelectorTextContains('body', 'HTTP Services');
        $this->assertSelectorTextContains('body', 'SLA History');
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        // assert all service action forms contain CSRF token
        $forms = $crawler->filter('form[action="/service/action/runner"]');
        $this->assertGreaterThan(0, $forms->count());
        $this->assertCount($forms->count(), $forms->filter('input[name="csrf_token"]:not([value=""])'));
    }

    /**
     * Test load monitoring config page
     *
     * @return void
     */
    public function testLoadMonitoringConfigPage(): void
    {
        $this->client->request('GET', '/manager/monitoring/config');

        // assert response
        $this->assertSelectorTextContains('title', 'Admin suite');
        $this->assertAnySelectorTextContains('p', 'Service monitoring settings');
        $this->assertSelectorExists('a[title="Back to monitoring dashboard"]');
        $this->assertSelectorTextContains('body', 'Services Configuration');
        $this->assertSelectorTextContains('body', 'Service Name:');
        $this->assertSelectorTextContains('body', 'Type:');
        $this->assertSelectorTextContains('body', 'Display Name:');
        $this->assertSelectorTextContains('body', 'Display:');
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test load service detail page
     *
     * @return void
     */
    public function testLoadServiceDetailPage(): void
    {
        $crawler = $this->client->request('GET', '/manager/monitoring/service?service_name=apache2');

        // assert response
        $this->assertSelectorTextContains('title', 'Admin suite');
        $this->assertAnySelectorTextContains('p', 'Service monitoring details');
        $this->assertSelectorExists('a[title="Back to monitoring dashboard"]');
        $this->assertSelectorTextContains('body', 'Service monitoring details');
        $this->assertSelectorTextContains('body', 'Service Information');
        $this->assertSelectorTextContains('body', 'Configuration');
        $this->assertSelectorTextContains('body', 'SLA History');
        $this->assertSelectorTextContains('body', 'Configuration Files');
        $this->assertSelectorTextContains('body', 'Service Actions');
        $this->assertSelectorExists('button:contains("Restart Service")');
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        // assert all service action forms contain CSRF token
        $forms = $crawler->filter('form[action="/service/action/runner"]');
        $this->assertGreaterThan(0, $forms->count());
        $this->assertCount($forms->count(), $forms->filter('input[name="csrf_token"]:not([value=""])'));
    }

    /**
     * Test load service detail page with metrics
     *
     * @return void
     */
    public function testLoadServiceDetailPageWithMetrics(): void
    {
        $this->client->request('GET', '/manager/monitoring/service?service_name=becvar.xyz');

        // assert response
        $this->assertSelectorTextContains('title', 'Admin suite');
        $this->assertSelectorTextContains('body', 'Service monitoring details');
        $this->assertSelectorTextContains('body', 'HTTP Service Details');
        $this->assertSelectorTextContains('body', 'URL:');
        $this->assertSelectorTextContains('body', 'Max Response Time:');
        $this->assertSelectorTextContains('body', 'SLA History');
        $this->assertSelectorTextContains('body', 'Service Metrics');
        $this->assertSelectorTextContains('body', 'Service Visitors');
        $this->assertSelectorTextContains('body', 'Referers');
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test service detail page with invalid service name
     *
     * @return void
     */
    public function testServiceDetailPageWithInvalidServiceName(): void
    {
        $this->client->request('GET', '/manager/monitoring/service?service_name=invalid_service');

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * Test service detail page escapes stored visitor referers
     *
     * @return void
     */
    public function testServiceDetailPageEscapesVisitorReferers(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        // store malicious referers (short, long and url with attribute injection)
        $referers = [
            '<script>xss1()</script>',
            'x onmouseover=xss2() long-enough-to-be-truncated',
            'https://evil.test/ onmouseover=xss3() long-enough'
        ];
        $visitors = [];
        foreach ($referers as $index => $referer) {
            $visitor = new ServiceVisitor();
            $visitor->setServiceName('becvar.xyz')
                ->setLastVisitTime(new DateTimeImmutable('+1 day'))
                ->setIpAddress('192.0.2.' . $index)
                ->setLocation('Unknown')
                ->setReferer($referer)
                ->setUserAgent('Test Agent');
            $entityManager->persist($visitor);
            $visitors[] = $visitor;
        }
        $entityManager->flush();

        try {
            $crawler = $this->client->request('GET', '/manager/monitoring/service?service_name=becvar.xyz');

            // assert response
            $this->assertResponseStatusCodeSame(Response::HTTP_OK);
            $content = (string) $this->client->getResponse()->getContent();
            $this->assertStringContainsString('&lt;script&gt;xss1()&lt;/script&gt;', $content);
            $this->assertStringNotContainsString('<script>xss1()', $content);
            $this->assertCount(0, $crawler->filter('[onmouseover]'));
        } finally {
            // remove testing data
            /** @var EntityManagerInterface $entityManager */
            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            foreach ($visitors as $visitor) {
                $storedVisitor = $entityManager->find(ServiceVisitor::class, $visitor->getId());
                if ($storedVisitor !== null) {
                    $entityManager->remove($storedVisitor);
                }
            }
            $entityManager->flush();
        }
    }

    /**
     * Tcp service pages data provider
     *
     * @return array<string, array{string, bool, array<int, string>}> The page url, port status and expected texts
     */
    public static function provideTcpServicePages(): array
    {
        $detailUrl = '/manager/monitoring/service?service_name=db-server';

        return [
            'dashboard online' => ['/manager/monitoring', true, ['TCP Services', 'Database server', 'ONLINE', '192.0.2.10:3306']],
            'dashboard offline' => ['/manager/monitoring', false, ['TCP Services', 'Database server', 'OFFLINE', '192.0.2.10:3306']],
            'config' => ['/manager/monitoring/config', true, ['Database server', 'tcp', '192.0.2.10', '3306']],
            'detail online' => [$detailUrl, true, ['TCP Service Details', 'ONLINE', '192.0.2.10', '3306']],
            'detail offline' => [$detailUrl, false, ['TCP Service Details', 'OFFLINE', '192.0.2.10', '3306']]
        ];
    }

    /**
     * Test monitoring pages with tcp service
     *
     * @param string $url The page url
     * @param bool $isOnline The port status
     * @param array<int, string> $expectedTexts The expected page texts
     *
     * @return void
     */
    #[DataProvider('provideTcpServicePages')]
    public function testLoadMonitoringPagesWithTcpService(string $url, bool $isOnline, array $expectedTexts): void
    {
        // mock service list with single tcp service
        $serviceManagerMock = $this->createMock(ServiceManager::class);
        $serviceManagerMock->method('isUfwRunning')->willReturn(!$isOnline);
        $serviceManagerMock->method('checkTcpPort')->with('192.0.2.10', 3306)->willReturn(['isOnline' => $isOnline, 'responseTime' => 1.0]);
        $serviceManagerMock->method('getServicesList')->willReturn([
            'db-server' => [
                'service_name' => 'db-server',
                'display_name' => 'Database server',
                'type' => 'tcp',
                'ip' => '192.0.2.10',
                'port' => 3306,
                'monitoring' => true,
                'display' => true
            ]
        ]);
        self::getContainer()->set(ServiceManager::class, $serviceManagerMock);

        $this->client->request('GET', $url);

        // assert response
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        foreach ($expectedTexts as $text) {
            $this->assertSelectorTextContains('body', $text);
        }
    }
}
