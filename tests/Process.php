<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests;

/**
 * a run of a program in a process of its own, to its end
 */
final readonly class Process
{
    private function __construct(
        public int $exitCode,
        public string $output,
        public string $errorOutput,
    ) {}

    /**
     * runs the command with its input and waits for its end.
     * the input and the error output go through temporary files:
     * through pipes, the program and the test would block each other
     * once one of them filled a pipe that the other does not read
     *
     * @param non-empty-list<string> $command
     * @param array<string, string> $environment the variables
     *        that the program gets besides those of the test
     */
    public static function run(
        array $command,
        string $input = '',
        ?string $directory = null,
        array $environment = [],
    ): self {
        $inputFile = tmpfile();
        $errorFile = tmpfile();

        if ($inputFile === false || $errorFile === false) {
            throw new \RuntimeException('PHP made no temporary file.');
        }

        fwrite($inputFile, $input);
        rewind($inputFile);
        $process = proc_open(
            $command,
            [0 => $inputFile, 1 => ['pipe', 'w'], 2 => $errorFile],
            $pipes,
            $directory,
            [...getenv(), ...$environment],
        );

        if ($process === false) {
            throw new \RuntimeException("PHP did not start {$command[0]}.");
        }

        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);
        fclose($inputFile);
        rewind($errorFile);
        $errorOutput = stream_get_contents($errorFile);
        fclose($errorFile);

        return new self($exitCode, (string) $output, (string) $errorOutput);
    }
}
