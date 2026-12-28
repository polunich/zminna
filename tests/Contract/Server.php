<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract;

/**
 * a web server of PHP in a process of its own,
 * which answers each request by one script
 */
final readonly class Server
{
    /**
     * ends the wait for a server that hangs.
     * a server listens within 70 milliseconds of its start,
     * measured with one starting on each of 20 cores:
     * the limit leaves room for a machine many times slower
     */
    private const START_TIMEOUT_SECONDS = 30;

    /**
     * what the server logs once it listens, with its port
     */
    private const START_MESSAGE = '~\(http://127\.0\.0\.1:(\d+)\) started~';

    /**
     * @param resource $process
     */
    private function __construct(
        private mixed $process,
        private string $logFile,
        public int $port,
    ) {}

    /**
     * starts the server on a free port and waits until it listens.
     * its log goes to a file: a pipe that nobody reads would block it
     *
     * @param array<string, string> $environment
     */
    public static function start(string $script, array $environment = []): self
    {
        $logFile = (string) tempnam(sys_get_temp_dir(), 'server-');
        $log = ['file', $logFile, 'a'];
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:0', $script],
            [1 => $log, 2 => $log],
            $pipes,
            null,
            [...getenv(), ...$environment],
        );

        if ($process === false) {
            throw new \RuntimeException('PHP did not start a web server.');
        }

        $deadline = hrtime(true) + self::START_TIMEOUT_SECONDS * 1_000_000_000;

        do {
            usleep(10_000);
            $output = (string) file_get_contents($logFile);

            if (preg_match(self::START_MESSAGE, $output, $match) === 1) {
                return new self($process, $logFile, (int) $match[1]);
            }
        } while (
            proc_get_status($process)['running'] && hrtime(true) < $deadline
        );

        self::end($process, $logFile);

        throw new \RuntimeException(
            "the web server of PHP does not listen on a port: {$output}",
        );
    }

    public function stop(): void
    {
        self::end($this->process, $this->logFile);
    }

    /**
     * @param resource $process
     */
    private static function end(mixed $process, string $logFile): void
    {
        proc_terminate($process);
        proc_close($process);
        unlink($logFile);
    }
}
