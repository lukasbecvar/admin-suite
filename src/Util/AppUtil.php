<?php

namespace App\Util;

use Exception;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Class AppUtil
 *
 * Util with basic app, env & config methods
 *
 * @package App\Util
 */
class AppUtil
{
    private JsonUtil $jsonUtil;
    private KernelInterface $kernelInterface;

    public function __construct(JsonUtil $jsonUtil, KernelInterface $kernelInterface)
    {
        $this->jsonUtil = $jsonUtil;
        $this->kernelInterface = $kernelInterface;
    }

    /**
     * Check if host running on FreeBSD (server util wrapper)
     *
     * @return bool True if host running on FreeBSD, false otherwise
     */
    public function isHostRunningOnFreeBSD(): bool
    {
        return strtolower(substr(PHP_OS, 0, 3)) == 'fre';
    }

    /**
     * Check if app is running in docker container with access to the docker host
     *
     * @return bool True if system commands should be executed on the docker host, false otherwise
     */
    public function isHostModeEnabled(): bool
    {
        return ($_ENV['HOST_MODE'] ?? 'false') === 'true';
    }

    /**
     * Get the command prefix used to execute system commands with root privileges
     *
     * The command is executed on the docker host when host mode is enabled
     *
     * @return string The command prefix with trailing space
     */
    public function getSudoPath(): string
    {
        if ($this->isHostModeEnabled()) {
            return $this->getLocalSudoPath() . '/usr/local/bin/admin-suite-host ';
        }

        return $this->getLocalSudoPath();
    }

    /**
     * Read system file (from the docker host when host mode is enabled)
     *
     * @param string $path The path to the file
     *
     * @return string The file content, empty string if the file cannot be read
     */
    public function readSystemFile(string $path): string
    {
        if ($this->isHostModeEnabled()) {
            return (string) shell_exec($this->getSudoPath() . 'cat ' . escapeshellarg($path) . ' 2>/dev/null');
        }

        return (string) @file_get_contents($path);
    }

    /**
     * Get the sudo command path for the current operating system
     *
     * The command is always executed in the environment where the app is running
     *
     * @return string The sudo command with trailing space
     */
    public function getLocalSudoPath(): string
    {
        static $sudoPath = null;
        if ($sudoPath === null) {
            $sudoPath = $this->isHostRunningOnFreeBSD() ? '/usr/local/bin/sudo ' : 'sudo ';
        }
        return $sudoPath;
    }

    /**
     * Get the sudoers file path for the current operating system
     *
     * @return string The sudoers file path
     */
    public function getSudoersPath(): string
    {
        return $this->isHostRunningOnFreeBSD() ? '/usr/local/etc/sudoers' : '/etc/sudoers';
    }

    /**
     * Convert FreeBSD syslog line (e.g. "Aug  6 19:17:42 host tag[123]: msg")
     * to journalctl short-iso format (e.g. "2026-08-06T19:17:42+0200 host tag[123]: msg")
     *
     * @param string $line The syslog line
     *
     * @return string The converted line (unchanged when format does not match)
     */
    public function formatSyslogLineToIso(string $line): string
    {
        if (preg_match('/^(\w{3})\s{1,2}(\d{1,2})\s(\d{2}):(\d{2}):(\d{2})\s+(.+)$/', $line, $matches)) {
            $months = [
                'Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6,
                'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12
            ];

            if (isset($months[$matches[1]])) {
                return sprintf(
                    '%04d-%02d-%02dT%02d:%02d:%02d%s %s',
                    (int) date('Y'),
                    $months[$matches[1]],
                    (int) $matches[2],
                    (int) $matches[3],
                    (int) $matches[4],
                    (int) $matches[5],
                    date('O'),
                    $matches[6]
                );
            }
        }

        return $line;
    }

    /**
     * Generate random key
     *
     * @param int $length The key length
     *
     * @return string The generated key
     */
    public function generateKey(int $length = 16): string
    {
        // check if length is valid
        if ($length < 1) {
            throw new InvalidArgumentException('Length must be greater than 0.');
        }

        return bin2hex(random_bytes($length));
    }

    /**
     * Get application root directory
     *
     * @return string The application root directory
     */
    public function getAppRootDir(): string
    {
        return $this->kernelInterface->getProjectDir();
    }

    /**
     * Check if request is running over SSL
     *
     * @return bool True if request is secured via SSL, false otherwise
     */
    public function isSsl(): bool
    {
        // check if HTTPS header is set
        return isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] == 1 || strtolower($_SERVER['HTTPS']) === 'on');
    }

    /**
     * Check if assets exist
     *
     * @return bool True if assets exist, false otherwise
     */
    public function isAssetsExist(): bool
    {
        return file_exists($this->getAppRootDir() . '/public/assets/');
    }

    /**
     * Check if application is in development mode
     *
     * @return bool True if application is in development mode, false otherwise
     */
    public function isDevMode(): bool
    {
        // get env name
        $envName = $this->getEnvValue('APP_ENV');
        if ($envName == 'dev' || $envName == 'test') {
            return true;
        }

        return false;
    }

    /**
     * Check if SSL only is enabled
     *
     * @return bool True if SSL only is enabled, false otherwise
     */
    public function isSSLOnly(): bool
    {
        return $this->getEnvValue('SSL_ONLY') === 'true';
    }

    /**
     * Check if application is in maintenance mode
     *
     * @return bool True if application is in maintenance mode, false otherwise
     */
    public function isMaintenance(): bool
    {
        return $this->getEnvValue('MAINTENANCE_MODE') === 'true';
    }

    /**
     * Check if database logging is enabled
     *
     * @return bool True if database logging is enabled, false otherwise
     */
    public function isDatabaseLoggingEnabled(): bool
    {
        return $this->getEnvValue('DATABASE_LOGGING') === 'true';
    }

    /**
     * Get environment variable value
     *
     * @param string $key The environment variable key
     *
     * @return string The environment variable value
     */
    public function getEnvValue(string $key): string
    {
        return $_ENV[$key];
    }

    /**
     * Get hasher configuration
     *
     * @return array<int> The hasher configuration
     */
    public function getHasherConfig(): array
    {
        return [
            'memory_cost' => (int) $this->getEnvValue('MEMORY_COST'),
            'time_cost' => (int) $this->getEnvValue('TIME_COST'),
            'threads' => (int) $this->getEnvValue('THREADS')
        ];
    }

    /**
     * Get directory with custom suite configs (overrides of the default configs)
     *
     * @return string The custom configs directory (app root directory by default)
     */
    public function getCustomConfigDir(): string
    {
        $customConfigDir = rtrim($_ENV['SUITE_CONFIG_DIR'] ?? '', '/');
        return $customConfigDir !== '' ? $customConfigDir : $this->getAppRootDir();
    }

    /**
     * Load config file (json files only)
     *
     * @param string $configFile The config file to load
     *
     * @return array<mixed>|null The config file content, null if the file does not exist
     */
    public function loadConfig(string $configFile): ?array
    {
        // path to suite configs folder
        $configPath = $this->getAppRootDir() . '/config/suite/' . $configFile;

        // set config path to specified file
        $customConfigPath = $this->getCustomConfigDir() . '/' . $configFile;
        if (file_exists($customConfigPath)) {
            $configPath = $customConfigPath;
        }

        // load config file
        $config = $this->jsonUtil->getJson($configPath);
        return $config;
    }

    /**
     * Calculate maximum number of pages
     *
     * @param ?int $totalItems The total number of items
     * @param ?int $itemsPerPage The number of items per page
     *
     * @return int|float The maximum number of pages
     */
    public function calculateMaxPages(?int $totalItems, ?int $itemsPerPage): int|float
    {
        // validate inputs to make sure they are positive integers
        if ($totalItems <= 0 || $itemsPerPage <= 0) {
            return 0;
        }

        // calculate maximum number of pages
        $maxPages = ceil($totalItems / $itemsPerPage);

        // return maximum number of pages
        return $maxPages;
    }

    /**
     * Get config from yaml file
     *
     * @param string $configFile The config file name
     *
     * @return mixed The config data
     */
    public function getYamlConfig(string $configFile): mixed
    {
        return Yaml::parseFile($this->getAppRootDir() . '/config/' . $configFile);
    }

    /**
     * Check if feature flag is disabled
     *
     * @param string $featureFlag The feature flag to check
     *
     * @return bool True if feature flag is disabled, false otherwise
     */
    public function isFeatureFlagDisabled(string $featureFlag): bool
    {
        // get feature flags config
        $disabledFeatureFlags = $this->loadConfig('feature-flags.json');

        // check if feature flag is disabled
        return isset($disabledFeatureFlags[$featureFlag]) && $disabledFeatureFlags[$featureFlag] === false;
    }

    /**
     * Update environment variable value
     *
     * @param string $key The environment variable key
     * @param string $value The environment variable value
     *
     * @throws Exception If the environment variable update fails
     */
    public function updateEnvValue(string $key, string $value): void
    {
        // get base .env file
        $mainEnvFile = $this->getAppRootDir() . '/.env';

        // chec if .env file exists
        if (!file_exists($mainEnvFile)) {
            throw new Exception('.env file not found');
        }

        // load base .env file content
        $mainEnvContent = file_get_contents($mainEnvFile);
        if ($mainEnvContent === false) {
            throw new Exception('Failed to read .env file');
        }

        // load current environment name
        if (preg_match('/^APP_ENV=(\w+)$/m', $mainEnvContent, $matches)) {
            $env = $matches[1];
        } else {
            throw new Exception('APP_ENV not found in .env file');
        }

        // get current environment file
        $envFile = $this->getAppRootDir() . '/.env.' . $env;

        // check if current environment file exists
        if (!file_exists($envFile)) {
            throw new Exception(".env.$env file not found");
        }

        // get current environment content
        $envContent = file_get_contents($envFile);

        // check if current environment loaded correctly
        if ($envContent === false) {
            throw new Exception("Failed to read .env.$env file");
        }

        try {
            if (preg_match('/^' . $key . '=.*/m', $envContent, $matches)) {
                $newEnvContent = preg_replace('/^' . $key . '=.*/m', "$key=$value", $envContent);

                // write new content to environment file
                if (file_put_contents($envFile, $newEnvContent) === false) {
                    throw new Exception('Failed to write to .env ' . $env . ' file');
                }
            } else {
                throw new Exception($key . ' not found in .env file');
            }
        } catch (Exception $e) {
            throw new Exception('Error to update environment variable: ' . $e->getMessage());
        }
    }

    /**
     * Round times in array
     *
     * @param array<string> $values The array of values
     *
     * @return array<string> The array of rounded values
     */
    public function roundTimesInArray(array $values): array
    {
        return array_map(function (string $value) {
            if (preg_match('/^\d{2}:\d{2}$/', $value)) {
                [$hour, $minute] = explode(':', $value);
                if ($minute >= 30) {
                    $hour = (intval($hour) + 1) % 24;
                }
                return sprintf('%02d:00', $hour);
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
                [$date, $time] = explode(' ', $value);
                [$hour, $minute] = explode(':', $time);
                if ($minute >= 30) {
                    $hour = (intval($hour) + 1) % 24;
                }
                return sprintf('%s %02d:00', $date, $hour);
            }
            return $value;
        }, $values);
    }

    /**
     * Format bytes into human readable format
     *
     * @param int $bytes Number of bytes
     *
     * @return string Formatted string
     */
    public function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;

        while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
            $bytes /= 1024;
            $unitIndex++;
        }

        return round($bytes, 2) . ' ' . $units[$unitIndex];
    }
}
