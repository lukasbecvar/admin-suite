<?php

namespace App\Manager;

use Exception;
use App\Util\AppUtil;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class ServiceManager
 *
 * Manager for managing services on the system
 *
 * @package App\Manager
 */
class ServiceManager
{
    private AppUtil $appUtil;
    private LogManager $logManager;
    private AuthManager $authManager;
    private ErrorManager $errorManager;

    public function __construct(
        AppUtil $appUtil,
        LogManager $logManager,
        AuthManager $authManager,
        ErrorManager $errorManager
    ) {
        $this->appUtil = $appUtil;
        $this->logManager = $logManager;
        $this->authManager = $authManager;
        $this->errorManager = $errorManager;
    }

    /**
     * Get services list from the services configuration file
     *
     * @return array<mixed>|null The services list, null
     */
    public function getServicesList(): ?array
    {
        return $this->appUtil->loadConfig('services-monitoring.json');
    }

    /**
     * Check if services list file exists
     *
     * @return bool The services list file exists, false otherwise
     */
    public function isServicesListExist(): bool
    {
        // check if services list exist
        if ($this->getServicesList() != null) {
            return true;
        }

        return false;
    }

    /**
     * Run systemd action on for specified service
     *
     * @param string $serviceName The name of the service
     * @param string $action The action to run on the service
     *
     * @return void
     */
    public function runSystemdAction(string $serviceName, string $action): void
    {
        // check if user logged in
        if (!$this->authManager->isUserLogedin()) {
            $this->errorManager->handleError(
                message: 'error action runner is only for authenticated users',
                code: Response::HTTP_UNAUTHORIZED
            );
        }

        $command = null;

        // check if system is running on FreeBSD
        if ($this->appUtil->isHostRunningOnFreeBSD()) {
            // build action command for FreeBSD service command /usr/sbin is not in the web user PATH, use absolute path
            $command = $this->appUtil->getSudoPath() . '/usr/sbin/service ' . $serviceName . ' ' . $action;
        } else {
            // check if action is related to ufw
            if ($serviceName == 'ufw') {
                $command = $this->appUtil->getSudoPath() . 'ufw ' . $action;
            } else {
                // build action command
                $command = $this->appUtil->getSudoPath() . 'systemctl ' . $action . ' ' . $serviceName;
            }
        }

        /** @var \App\Entity\User $user logged user */
        $user = $this->authManager->getLoggedUserRepository();

        // log action-runner event
        $this->logManager->log(
            name: 'action-runner',
            message: $user->getUsername() . ' ' . $action . ' ' . $serviceName,
            level: LogManager::LEVEL_WARNING
        );

        // executed action command
        $this->executeCommand($command);
    }

    /**
     * Check if service is running
     *
     * @param string $service The name of the service
     *
     * @return bool The service is running, false otherwise
     */
    public function isServiceRunning(string $service): bool
    {
        try {
            // check if system is running on FreeBSD
            if ($this->appUtil->isHostRunningOnFreeBSD()) {
                // execute FreeBSD service status command (exit code indicates running state)
                // /usr/sbin is not in the web user PATH, use absolute path
                // sudo is required because rc.subr check_pidfile() uses kill -0,
                // which fails with EPERM when the service runs under a different user
                $command = $this->appUtil->getSudoPath() . '/usr/sbin/service ' . $service . ' status';
                exec($command, $output, $resultCode);
                return $resultCode === 0;
            }

            // sudo is required only to access the docker host
            $commandPrefix = $this->appUtil->isHostModeEnabled() ? $this->appUtil->getSudoPath() : '';
            $output = shell_exec($commandPrefix . 'systemctl is-active ' . $service);
        } catch (Exception $e) {
            $this->errorManager->handleError(
                message: 'error to get service status: ' . $e->getMessage(),
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }

        if ($output == null) {
            return false;
        }

        // check if service running
        if (trim($output) == 'active') {
            return true;
        }

        return false;
    }

    /**
     * Check if process is running
     *
     * @param string $process The name of the process
     *
     * @return bool The process is running, false otherwise
     */
    public function isProcessRunning(string $process): bool
    {
        $pids = [];
        $resultCode = 0;
        exec('pgrep ' . escapeshellarg($process), $pids, $resultCode);
        if ($resultCode > 1) {
            $this->errorManager->handleError(
                message: 'Error checking process',
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }

        // check if outputed pid
        if (empty($pids)) {
            return false;
        }

        return true;
    }

    /**
     * Check if UFW (Uncomplicated Firewall) is running
     *
     * @return bool UFW is running, false otherwise
     */
    public function isUfwRunning(): bool
    {
        // check if system is running on FreeBSD
        if ($this->appUtil->isHostRunningOnFreeBSD()) {
            return false;
        }

        // execute command
        $output = shell_exec($this->appUtil->getSudoPath() . 'ufw status');

        // check if output is a string
        if (is_string($output)) {
            // check if UFW is running
            if (str_starts_with($output, 'Status: active')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Execute command on the system
     *
     * @param string $command The command to execute
     *
     * @return void
     */
    public function executeCommand(string $command): void
    {
        $output = [];
        $resultCode = 0;
        exec($command . ' 2>&1', $output, $resultCode);
        if ($resultCode !== 0) {
            $this->errorManager->handleError(
                message: 'Error executing command: ' . implode("\n", $output),
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Check if website is online
     *
     * @param string $url The URL of the website
     *
     * @return array<mixed> The results of the check (keys: isOnline, responseTime, responseCode)
     */
    public function checkWebsiteStatus(string $url): array
    {
        // initialize cURL session
        $ch = curl_init($url);

        if ($ch === false) {
            $this->errorManager->handleError(
                message: 'error to check website status: ' . $url,
                code: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }

        // set options
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        // start timing
        $start = microtime(true);

        // execute cURL session
        curl_exec($ch);

        // get the response code
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // end timing
        $end = microtime(true);
        $responseTime = round(($end - $start) * 1000);

        // determine if the site is online
        $isOnline = ($httpCode >= Response::HTTP_OK);

        // return array with results
        return [
            'isOnline' => $isOnline,
            'responseTime' => $responseTime,
            'responseCode' => $httpCode
        ];
    }

    /**
     * Check if TCP port is open
     *
     * @param string $ip The IP address (or hostname) of the service
     * @param int $port The TCP port number
     * @param int $timeout The connection timeout in seconds
     *
     * @return array{isOnline: bool, responseTime: float} The results of the check
     */
    public function checkTcpPort(string $ip, int $port, int $timeout = 3): array
    {
        // check if connection target is valid
        if ($ip === '' || $port < 1 || $port > 65535) {
            return ['isOnline' => false, 'responseTime' => 0.0];
        }

        // wrap IPv6 address to brackets
        $host = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? '[' . $ip . ']' : $ip;

        // try to open connection (warning is suppressed because closed port is expected state)
        $start = microtime(true);
        $connection = @stream_socket_client('tcp://' . $host . ':' . $port, $errorCode, $errorMessage, $timeout);
        $responseTime = round((microtime(true) - $start) * 1000);

        // check if connection was established
        if ($connection === false) {
            return ['isOnline' => false, 'responseTime' => $responseTime];
        }

        fclose($connection);
        return ['isOnline' => true, 'responseTime' => $responseTime];
    }
}
