<?php

namespace Tests\Unit\Util;

use App\Util\AppUtil;
use App\Util\CacheUtil;
use App\Util\ServerUtil;
use App\Manager\LogManager;
use App\Manager\ErrorManager;
use App\Manager\ServiceManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Class ServerUtilTest
 *
 * Test cases for server util
 *
 * @package Tests\Unit\Util
 */
#[CoversClass(ServerUtil::class)]
class ServerUtilTest extends TestCase
{
    private ServerUtil $serverUtil;
    private ErrorManager $errorManager;
    private AppUtil & MockObject $appUtilMock;
    private CacheUtil & MockObject $cacheUtilMock;
    private LogManager & MockObject $logManagerMock;
    private ServiceManager & MockObject $serviceManagerMock;

    protected function setUp(): void
    {
        // mock dependencies
        $this->appUtilMock = $this->createMock(AppUtil::class);
        $this->cacheUtilMock = $this->createMock(CacheUtil::class);
        $this->errorManager = $this->createMock(ErrorManager::class);
        $this->logManagerMock = $this->createMock(LogManager::class);
        $this->serviceManagerMock = $this->createMock(ServiceManager::class);

        // create server util instance
        $this->serverUtil = new ServerUtil(
            $this->appUtilMock,
            $this->cacheUtilMock,
            $this->logManagerMock,
            $this->errorManager,
            $this->serviceManagerMock
        );
    }

    /**
     * Test get host uptime
     *
     * @return void
     */
    public function testGetHostUptime(): void
    {
        // call tested method
        $result = $this->serverUtil->getHostUptime();

        // assert result
        $this->assertIsString($result);
        $this->assertNotEmpty($result);
    }

    /**
     * Test get cpu usage
     *
     * @return void
     */
    public function testGetCpuUsage(): void
    {
        // call tested method
        $result = $this->serverUtil->getCpuUsage();

        // assert result
        $this->assertIsFloat($result);
        $this->assertGreaterThanOrEqual(0, $result);
        $this->assertLessThanOrEqual(100, $result);
    }

    /**
     * Test get ram usage
     *
     * @return void
     */
    public function testGetRamUsage(): void
    {
        // call tested method
        $result = $this->serverUtil->getRamUsage();

        // assert result
        $this->assertIsArray($result);
        $this->assertArrayHasKey('used', $result);
        $this->assertArrayHasKey('free', $result);
        $this->assertArrayHasKey('total', $result);
    }

    /**
     * Test get ram usage percentage
     *
     * @return void
     */
    public function testGetRamUsagePercentage(): void
    {
        // call tested method
        $result = $this->serverUtil->getRamUsagePercentage();

        // assert result
        $this->assertIsInt($result);
        $this->assertGreaterThanOrEqual(0, $result);
        $this->assertLessThanOrEqual(100, $result);
    }

    /**
     * Test get storage usage
     *
     * @return void
     */
    public function testGetStorageUsage(): void
    {
        // call tested method
        $result = $this->serverUtil->getStorageUsage();

        // assert result
        $this->assertIsInt($result);
    }

    /**
     * Test get drive usage percentage
     *
     * @return void
     */
    public function testGetDriveUsagePercentage(): void
    {
        // call tested method
        $result = $this->serverUtil->getDriveUsagePercentage();

        // assert result
        $this->assertIsString($result);
        $this->assertIsNumeric($result);
    }

    /**
     * Test get web username
     *
     * @return void
     */
    public function testGetWebUsername(): void
    {
        // call tested method
        $result = $this->serverUtil->getWebUsername();

        // assert result
        $this->assertIsString($result);
    }

    /**
     * Test check is system supported
     *
     * @return void
     */
    public function testCheckIsSystemSupported(): void
    {
        // call tested method
        $result = $this->serverUtil->isSystemSupported();

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test check is web user sudo
     *
     * @return void
     */
    public function testIsWebUserSudo(): void
    {
        // call tested method
        $result = $this->serverUtil->isWebUserSudo();

        // assert result
        $this->assertIsBool($result);
    }


    /**
     * Test get software info
     *
     * @return void
     */
    public function testGetSoftwareInfo(): void
    {
        // call tested method
        $result = $this->serverUtil->getSystemInfo();

        // assert result
        $this->assertIsArray($result);
        $this->assertArrayHasKey('kernel_version', $result);
        $this->assertArrayHasKey('kernel_arch', $result);
        $this->assertArrayHasKey('operating_system', $result);
    }

    /**
     * Test get system installation date
     *
     * @return void
     */
    public function testGetSystemInstallInfo(): void
    {
        // call tested method
        $result = $this->serverUtil->getSystemInstallInfo();

        // assert result
        $this->assertIsString($result);
    }

    /**
     * Test check if a service is installed
     *
     * @return void
     */
    public function testCheckIsServiceInstalled(): void
    {
        // call tested method
        $result = $this->serverUtil->isServiceInstalled('nginx');

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test check if a php extension is installed
     *
     * @return void
     */
    public function testCheckIsPhpExtensionInstalled(): void
    {
        // call tested method
        $result = $this->serverUtil->isPhpExtensionInstalled('curl');

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test get network stats
     *
     * @return void
     */
    public function testGetNetworkStats(): void
    {
        // mock env config
        $this->appUtilMock->expects($this->exactly(2))->method('getEnvValue')->willReturnMap([
            ['NETWORK_INTERFACE', 'eth0'],
            ['NETWORK_SPEED_MAX', '1000']
        ]);

        // call tested method
        $result = $this->serverUtil->getNetworkStats();

        // assert result
        $this->assertIsArray($result);
        $this->assertArrayHasKey('pingToIp', $result);
        $this->assertArrayHasKey('interface', $result);
        $this->assertArrayHasKey('lastCheckTime', $result);
        $this->assertArrayHasKey('uploadMbps', $result);
        $this->assertArrayHasKey('downloadMbps', $result);
        $this->assertArrayHasKey('networkUsagePercent', $result);
        $this->assertArrayHasKey('pingMs', $result);
    }

    /**
     * Test get not installed requirements
     *
     * @return void
     */
    public function testGetNotInstalledRequirements(): void
    {
        // call tested method
        $result = $this->serverUtil->getNotInstalledRequirements();

        // assert result
        $this->assertIsArray($result);
    }

    /**
     * Test get process list
     *
     * @return void
     */
    public function testGetProcessList(): void
    {
        // call tested method
        $result = $this->serverUtil->getProcessList();

        // assert result
        $this->assertIsArray($result);
        $this->assertArrayHasKey('pid', $result[0]);
        $this->assertArrayHasKey('user', $result[0]);
        $this->assertArrayHasKey('process', $result[0]);
    }

    /**
     * Test check if system reboot is required
     *
     * @return void
     */
    public function testIsRebootRequired(): void
    {
        // call tested method
        $result = $this->serverUtil->isRebootRequired();

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test check if system update is available
     *
     * @return void
     */
    public function testIsUpdateAvailable(): void
    {
        // call tested method
        $result = $this->serverUtil->isUpdateAvailable();

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test check if directory has 777 permissions
     *
     * @return void
     */
    public function testCheckIfDirectoryHas777Permissions(): void
    {
        // call tested method
        $result = $this->serverUtil->checkIfDirectoryHas777Permissions('/var');

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test get ufw open ports
     *
     * @return void
     */
    public function testGetUfwOpenPorts(): void
    {
        // call tested method
        $result = $this->serverUtil->getUfwOpenPorts();

        // assert result
        $this->assertIsArray($result);
    }

    /**
     * Test get linux users
     *
     * @return void
     */
    public function testGetLinuxUsers(): void
    {
        // call tested method
        $users = $this->serverUtil->getLinuxUsers();

        // assert result
        $this->assertIsArray($users);
        $this->assertNotEmpty($users[0]);
        $this->assertArrayHasKey('username', $users[0]);
        $this->assertArrayHasKey('uid', $users[0]);
        $this->assertArrayHasKey('gid', $users[0]);
        $this->assertArrayHasKey('home', $users[0]);
        $this->assertArrayHasKey('shell', $users[0]);
        $this->assertArrayHasKey('has_sudo', $users[0]);
        $this->assertIsString($users[0]['username']);
        $this->assertIsInt($users[0]['uid']);
        $this->assertIsInt($users[0]['gid']);
        $this->assertIsString($users[0]['home']);
        $this->assertIsString($users[0]['shell']);
        $this->assertIsBool($users[0]['has_sudo']);
    }

    /**
     * Test check if directory is too big
     *
     * @return void
     */
    public function testCheckIfDirectoryIsTooBig(): void
    {
        // call tested method
        $result = $this->serverUtil->checkIfDirectoryIsTooBig('/var/log', 20);

        // assert result
        $this->assertIsBool($result);
    }

    /**
     * Test get diagnostic data
     *
     * @return void
     */
    public function testGetDiagnosticData(): void
    {
        // call tested method
        $diagnosticData = $this->serverUtil->getDiagnosticData();

        // assert that the result is an array
        $this->assertIsArray($diagnosticData);

        // assert that the result contains the expected keys
        $this->assertArrayHasKey('isSSL', $diagnosticData);
        $this->assertArrayHasKey('cpuUsage', $diagnosticData);
        $this->assertArrayHasKey('ramUsage', $diagnosticData);
        $this->assertArrayHasKey('isDevMode', $diagnosticData);
        $this->assertArrayHasKey('driveSpace', $diagnosticData);
        $this->assertArrayHasKey('webUsername', $diagnosticData);
        $this->assertArrayHasKey('isWebUserSudo', $diagnosticData);
        $this->assertArrayHasKey('rebootRequired', $diagnosticData);
        $this->assertArrayHasKey('updateAvailable', $diagnosticData);
        $this->assertArrayHasKey('notInstalledRequirements', $diagnosticData);
        $this->assertArrayHasKey('isLastMonitoringTimeCached', $diagnosticData);
        $this->assertArrayHasKey('websiteDirectoryPermissions', $diagnosticData);
    }

    /**
     * Test build empty network stats returns zeroed payload
     *
     * @return void
     */
    public function testBuildEmptyNetworkStatsReturnsZeroedPayload(): void
    {
        // call tested method
        $result = $this->serverUtil->buildEmptyNetworkStats('eth0', '1.1.1.1');

        // assert result
        $this->assertSame('1.1.1.1', $result['pingToIp']);
        $this->assertSame('eth0', $result['interface']);
        $this->assertSame(0.0, $result['uploadMbps']);
        $this->assertSame(0.0, $result['downloadMbps']);
        $this->assertSame('N/A', $result['linkSpeedMbps']);
        $this->assertSame('N/A', $result['pingMs']);
    }

    /**
     * Test calculate usage percent clamps values
     *
     * @return void
     */
    public function testCalculateUsagePercentClampsValues(): void
    {
        // call tested method
        $overutilized = $this->serverUtil->calculateUsagePercent(150.0, 100);
        $underutilized = $this->serverUtil->calculateUsagePercent(-10.0, 100);
        $noLink = $this->serverUtil->calculateUsagePercent(50.0, 0);

        // assert result
        $this->assertSame(100.0, $overutilized);
        $this->assertSame(0.0, $underutilized);
        $this->assertSame(0.0, $noLink);
    }

    /**
     * Test calculate bidirectional usage percent aggregates both directions
     *
     * @return void
     */
    public function testCalculateBidirectionalUsagePercentAggregatesBothDirections(): void
    {
        // call tested method
        $balancedLoad = $this->serverUtil->calculateBidirectionalUsagePercent(50.0, 50.0, 100);
        $overloaded = $this->serverUtil->calculateBidirectionalUsagePercent(400.0, 400.0, 100);
        $noLink = $this->serverUtil->calculateBidirectionalUsagePercent(10.0, 10.0, 0);

        // assert result
        $this->assertSame(50.0, $balancedLoad);
        $this->assertSame(100.0, $overloaded);
        $this->assertSame(0.0, $noLink);
    }

    /**
     * Enable host mode with fake docker host files
     *
     * @param array<string,string> $files The content of the host files indexed by path
     *
     * @return void
     */
    private function enableHostMode(array $files = []): void
    {
        // env command executes the command without changes
        $this->appUtilMock->method('isHostModeEnabled')->willReturn(true);
        $this->appUtilMock->method('getSudoPath')->willReturn('env ');
        $this->appUtilMock->method('readSystemFile')->willReturnCallback(fn(string $path): string => $files[$path] ?? '');
    }

    /**
     * Test detect default network interface from host routes
     *
     * @return void
     */
    public function testDetectDefaultInterfaceInHostMode(): void
    {
        $this->enableHostMode(['/proc/net/route' => implode("\n", [
            "Iface\tDestination\tGateway\tFlags\tRefCnt\tUse\tMetric\tMask\tMTU\tWindow\tIRTT",
            "wlan0\t00000000\t8A00000A\t0003\t0\t0\t600\t00000000\t0\t0\t0",
            "ens3\t00000000\t0100000A\t0003\t0\t0\t100\t00000000\t0\t0\t0",
            "docker0\t000011AC\t00000000\t0001\t0\t0\t0\t0000FFFF\t0\t0\t0"
        ])]);

        $this->assertSame('ens3', $this->serverUtil->detectDefaultInterface());
    }

    /**
     * Test detect default network interface without default route
     *
     * @return void
     */
    public function testDetectDefaultInterfaceWithoutDefaultRoute(): void
    {
        $this->enableHostMode();
        $this->assertNull($this->serverUtil->detectDefaultInterface());
    }

    /**
     * Test read network counters and link speed of the host interface
     *
     * @return void
     */
    public function testReadNetworkInterfaceInHostMode(): void
    {
        $this->enableHostMode([
            '/proc/net/dev' => "Inter-| Receive | Transmit\n\n  hosteth9: 1000 1 0 0 0 0 0 0 2000 2 0 0 0 0 0 0\n",
            '/sys/class/net/hosteth9/speed' => "2500\n"
        ]);

        $this->assertSame(['rx' => 1000, 'tx' => 2000], $this->serverUtil->readInterfaceCounters('hosteth9'));
        $this->assertSame(2500, $this->serverUtil->detectInterfaceSpeed('hosteth9'));
    }

    /**
     * Test get users from the docker host
     *
     * @return void
     */
    public function testGetLinuxUsersInHostMode(): void
    {
        $this->enableHostMode([
            '/etc/passwd' => "root:x:0:0:root:/root:/bin/bash\nhostuser:x:1234:1234::/home/hostuser:/bin/bash\n",
            '/etc/group' => "root:x:0:\nsudo:x:27:hostuser\n"
        ]);

        $users = $this->serverUtil->getLinuxUsers();
        $this->assertSame(['root', 'hostuser'], array_column($users, 'username'));
        $this->assertSame([false, true], array_column($users, 'has_sudo'));
    }

    /**
     * Test process owner is resolved from the docker host users
     *
     * @return void
     */
    public function testGetProcessListInHostMode(): void
    {
        $this->enableHostMode(['/etc/passwd' => 'hostuser:x:' . posix_getuid() . ":1234::/home/hostuser:/bin/bash\n"]);

        $users = array_column($this->serverUtil->getProcessList() ?? [], 'user', 'pid');
        $this->assertSame('hostuser', $users[getmypid()] ?? null);
    }

    /**
     * Test get storage usage of the docker host
     *
     * @return void
     */
    public function testGetStorageUsageInHostMode(): void
    {
        $this->enableHostMode();
        $percentage = $this->serverUtil->getDriveUsagePercentage();

        $this->assertGreaterThanOrEqual(0, $this->serverUtil->getStorageUsage());
        $this->assertIsNumeric($percentage);
        $this->assertLessThanOrEqual(100, (int) $percentage);
    }
}
