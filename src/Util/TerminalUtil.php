<?php

namespace App\Util;

use RuntimeException;
use Symfony\Component\Process\Process;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Class TerminalUtil
 *
 * Util with helper methods for terminal jobs
 *
 * @package App\Util
 */
class TerminalUtil
{
    private AppUtil $appUtil;
    private Filesystem $filesystem;

    public function __construct(Filesystem $filesystem, AppUtil $appUtil)
    {
        $this->filesystem = $filesystem;
        $this->appUtil = $appUtil;
    }

    /**
     * Generate job directory path
     *
     * @param string $sessionId The session identifier
     * @param string $jobId The job identifier
     * @param bool $autoCreate Whether to create the directory if it does not exist
     *
     * @return string The job directory path
     */
    public function getJobDirectory(string $sessionId, string $jobId, bool $autoCreate = true): string
    {
        $safeJobId = $this->sanitizeIdentifier($jobId);
        $directory = sprintf('%s/%s/%s', $this->appUtil->getAppRootDir() . '/var/terminal-jobs', $sessionId, $safeJobId);

        // check if directory exists
        if (!$this->filesystem->exists($directory)) {
            if (!$autoCreate) {
                throw new RuntimeException('Terminal job not found.');
            }

            $this->filesystem->mkdir($directory, 0700);
        }

        return $directory;
    }

    /**
     * Resolve existing directory on the docker host
     *
     * @param string $directory The directory path
     *
     * @return string|null The absolute directory path or null if the directory is not accessible
     */
    public function resolveHostDirectory(string $directory): ?string
    {
        $command = 'sh -c ' . escapeshellarg('cd -- "$1" && pwd') . ' sh ' . escapeshellarg($directory) . ' 2>/dev/null';
        exec($this->appUtil->getSudoPath() . $command, $output, $resultCode);

        return $resultCode === 0 && isset($output[0]) ? $output[0] : null;
    }

    /**
     * Build command used to execute terminal command on the docker host
     *
     * @param string $command The terminal command
     * @param string $user The user that should execute the command
     * @param string $workingDirectory The working directory on the docker host
     *
     * @return string The command
     */
    public function buildHostCommand(string $command, string $user, string $workingDirectory): string
    {
        return sprintf(
            '%s-u %s -D %s bash -lc %s',
            $this->appUtil->getSudoPath(),
            escapeshellarg($user),
            escapeshellarg($workingDirectory),
            escapeshellarg($command)
        );
    }

    /**
     * Get process ID for job if available
     *
     * @param string $jobDirectory The job directory path
     *
     * @return int|null The process ID or null if not available
     */
    public function getPid(string $jobDirectory): ?int
    {
        $pidFile = $jobDirectory . '/pid';

        // check if PID file exists
        if (!$this->filesystem->exists($pidFile)) {
            return null;
        }

        // read PID from file
        $pid = trim((string)@file_get_contents($pidFile));
        if ($pid === '' || !ctype_digit($pid)) {
            return null;
        }

        return (int) $pid;
    }

    /**
     * Check if process with provided PID is still running
     *
     * @param int|null $pid The process ID or null if not available
     *
     * @return bool True if the process is running, false otherwise
     */
    public function isProcessRunning(?int $pid): bool
    {
        if ($pid === null || $pid <= 0) {
            return false;
        }

        // use posix_kill with signal 0 to check process existence (works on FreeBSD and Linux)
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        // fallback: check procfs (Linux)
        if (is_dir('/proc')) {
            return file_exists(sprintf('/proc/%d', $pid));
        }

        // fallback: kill -0 via shell (FreeBSD has /bin/kill, /proc is not mounted by default)
        $killProcess = Process::fromShellCommandline(sprintf('/bin/kill -0 %d 2>/dev/null', $pid));
        $killProcess->run();

        return $killProcess->isSuccessful();
    }

    /**
     * Sanitize session/job identifiers to file-system-safe values
     *
     * @param string $value The identifier value
     *
     * @return string The sanitized identifier value
     */
    public function sanitizeIdentifier(string $value): string
    {
        $sanitized = preg_replace('/[^A-Za-z0-9_\-]/', '', $value);

        // check if sanitized value is empty
        if ($sanitized === null || $sanitized === '') {
            throw new RuntimeException('Unable to build terminal job identifier.');
        }

        return $sanitized;
    }

    /**
     * Read job metadata file
     *
     * @param string $jobDirectory The job directory path
     *
     * @return array<mixed> The metadata
     */
    public function readMeta(string $jobDirectory): array
    {
        $metaFile = $jobDirectory . '/meta.json';

        // check if metadata file exists
        if (!$this->filesystem->exists($metaFile)) {
            return [];
        }

        // read metadata file
        $content = (string)@file_get_contents($metaFile);
        if ($content === '') {
            return [];
        }

        /** @var array<mixed>|null $decoded */
        $decoded = json_decode($content, true);

        // check if metadata is valid
        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Build command used to spawn the job runner process
     *
     * @param string $jobDirectory The job directory path
     *
     * @return string The command
     */
    public function buildRunnerCommand(string $jobDirectory): string
    {
        $phpBinary = $this->resolvePhpBinary();
        $runnerScript = $this->appUtil->getAppRootDir() . '/bin/terminal-job-runner.php';

        $baseCommand = sprintf(
            'cd %s && %s %s --job=%s',
            escapeshellarg($this->appUtil->getAppRootDir()),
            escapeshellarg($phpBinary),
            escapeshellarg($runnerScript),
            escapeshellarg($jobDirectory)
        );

        $wrapped = sprintf('%s -lc %s', $this->resolveLoginShell(), escapeshellarg($baseCommand));
        return sprintf('%s > /dev/null 2>&1 & echo $!', $wrapped);
    }

    /**
     * Resolve login shell used to spawn terminal job processes
     *
     * FreeBSD does not ship bash by default, use the always available sh there
     *
     * @return string The login shell binary
     */
    private function resolveLoginShell(): string
    {
        return $this->appUtil->isHostRunningOnFreeBSD() ? 'sh' : 'bash';
    }

    /**
     * Get configured maximum runtime for a job
     *
     * @return int|null The maximum runtime in seconds or null if not set
     */
    public function getConfiguredMaxRuntime(): ?int
    {
        $raw = $_ENV['TERMINAL_JOB_MAX_RUNTIME']
            ?? $_SERVER['TERMINAL_JOB_MAX_RUNTIME']
            ?? getenv('TERMINAL_JOB_MAX_RUNTIME');

        if ($raw === false) {
            return null;
        }

        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }

        if (!is_numeric($value)) {
            return null;
        }

        $seconds = (int) $value;
        if ($seconds <= 0) {
            return null;
        }

        return $seconds;
    }

    /**
     * Wait until runner process persists its PID file
     *
     * @param string $pidFile The PID file path
     * @param int $attempts The number of attempts
     * @param int $sleepMicroseconds The sleep time in microseconds
     *
     * @return int|null The PID or null if not available
     */
    public function waitForPid(string $pidFile, int $attempts, int $sleepMicroseconds): ?int
    {
        for ($i = 0; $i < $attempts; $i++) {
            clearstatcache(true, $pidFile);

            // check if PID file exists
            if ($this->filesystem->exists($pidFile)) {
                $pidRaw = trim((string) @file_get_contents($pidFile));
                if ($pidRaw !== '' && ctype_digit($pidRaw)) {
                    return (int) $pidRaw;
                }
            }

            usleep($sleepMicroseconds);
        }

        return null;
    }

    /**
     * Locate input queue file for job
     *
     * @param string $jobDirectory The job directory path
     *
     * @return string The input file path
     */
    public function getInputFilePath(string $jobDirectory): string
    {
        return $jobDirectory . '/input.queue';
    }

    /**
     * Signal runner process to attempt graceful shutdown
     *
     * @param string $jobDirectory The job directory path
     *
     * @return void
     */
    public function requestStop(string $jobDirectory): void
    {
        $stopFile = $jobDirectory . '/stop.flag';
        $this->filesystem->dumpFile($stopFile, (string) time());
    }

    /**
     * Attempt to locate PHP CLI binary
     *
     * @return string The PHP binary path
     */
    public function resolvePhpBinary(): string
    {
        $candidates = [];

        // check if PHP is running as a CLI
        if (PHP_SAPI === 'cli') {
            $candidates[] = PHP_BINARY;
        }

        $candidates[] = PHP_BINDIR . '/php';
        $candidates[] = '/usr/bin/php';
        $candidates[] = '/usr/local/bin/php';

        foreach ($candidates as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return PHP_BINARY;
    }
}
