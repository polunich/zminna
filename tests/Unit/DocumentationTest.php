<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * every command that the documentation
 * and the recipes of the `Makefile` give
 * names only what the repository or the program itself declares:
 * a target of the `Makefile`,
 * a script of `composer.json` or a command of Composer,
 * a command of npm,
 * the services and the profiles of `environment/compose.yaml`,
 * and the hooks of `.pre-commit-config.yaml`.
 *
 * a command starts with `make`, `docker`, `composer`, `npm`
 * or `pre-commit`, after the variables that it sets, and holds more words:
 * a code span of one word is a name, as of the volume `pre-commit`.
 * it is a code span, a line of a fenced or an indented code block,
 * or a line of a recipe with its variables expanded,
 * each with the lines that a `\` at its end joins.
 * what `docker compose run` and `docker compose exec` run
 * in the container of a service is a command as well
 */
final class DocumentationTest extends TestCase
{
    /**
     * the programs whose commands the documentation and the recipes give
     */
    private const PROGRAMS = [
        'composer',
        'docker',
        'make',
        'npm',
        'pre-commit',
    ];

    /**
     * the commands of Composer itself
     * that the documentation and the recipes give,
     * as the documentation of Composer 2.11.4 names them (`doc/03-cli.md`)
     */
    private const COMPOSER_COMMANDS = ['dump-autoload', 'install', 'require'];

    /**
     * the commands of npm that the documentation and the recipes give,
     * as the documentation of npm 11.21.3 names them
     * (`docs/lib/content/commands`)
     */
    private const NPM_COMMANDS = ['ci'];

    /**
     * the commands of Docker, beside `docker compose`,
     * that the documentation and the recipes give,
     * as the reference of Docker 29.8.1 names them
     * (`docs/reference/commandline`)
     */
    private const DOCKER_COMMANDS = ['load', 'save'];

    /**
     * the options of `docker compose` itself that take a value,
     * as the reference of Docker Compose 5.8.1 lists them (`docs/reference`)
     */
    private const COMPOSE_VALUE_OPTIONS = [
        '--ansi',
        '--env-file',
        '--file',
        '-f',
        '--parallel',
        '--profile',
        '--progress',
        '--project-directory',
        '--project-name',
        '-p',
    ];

    /**
     * by command of Docker Compose, the options that take a value,
     * as the same reference lists them.
     * the service of `run` and of `exec` is the first word after their options,
     * and the services of `build`, `up`, `stop` and `down`
     * are every word that is no option
     */
    private const COMPOSE_COMMAND_VALUE_OPTIONS = [
        'build' => [
            '--build-arg',
            '--builder',
            '--memory',
            '-m',
            '--provenance',
            '--sbom',
            '--ssh',
        ],
        'down' => ['--rmi', '--timeout', '-t'],
        'exec' => ['--env', '-e', '--index', '--user', '-u', '--workdir', '-w'],
        'run' => [
            '--cap-add',
            '--cap-drop',
            '--entrypoint',
            '--env',
            '-e',
            '--env-from-file',
            '--label',
            '-l',
            '--name',
            '--publish',
            '-p',
            '--pull',
            '--user',
            '-u',
            '--volume',
            '-v',
            '--workdir',
            '-w',
        ],
        'stop' => ['--timeout', '-t'],
        'up' => [
            '--attach',
            '--exit-code-from',
            '--no-attach',
            '--pull',
            '--scale',
            '--timeout',
            '-t',
            '--wait-timeout',
        ],
    ];

    /**
     * the commands of Docker Compose that run a command
     * in the container of the service that they name
     */
    private const COMPOSE_CONTAINER_COMMANDS = ['exec', 'run'];

    /**
     * the options of `pre-commit run` that take a value,
     * as pre-commit 4.7.0 declares them (`pre_commit/main.py`).
     * `--files` takes every word up to the next option,
     * so a hook does not follow it
     */
    private const PRE_COMMIT_VALUE_OPTIONS = [
        '--checkout-type',
        '--color',
        '--commit-msg-filename',
        '--commit-object-name',
        '--config',
        '-c',
        '--from-ref',
        '--source',
        '-s',
        '--hook-stage',
        '--is-squash-merge',
        '--local-branch',
        '--pre-rebase-branch',
        '--pre-rebase-upstream',
        '--prepare-commit-message-source',
        '--remote-branch',
        '--remote-name',
        '--remote-url',
        '--rewrite-command',
        '--to-ref',
        '--origin',
        '-o',
    ];

    /**
     * a word that holds `=` sets a variable of make
     */
    #[Test]
    public function namesOnlyTargetsOfTheMakefile(): void
    {
        $named = [];

        foreach (self::commandsOf('make') as $words) {
            $named = [
                ...$named,
                ...array_filter(
                    self::operands($words, []),
                    static fn(string $word): bool => !str_contains($word, '='),
                ),
            ];
        }

        self::assertNotSame([], $named);
        self::assertSame(
            [],
            array_values(array_diff($named, self::makefileTargets())),
        );
    }

    #[Test]
    public function namesOnlyScriptsOfComposerJsonOrCommandsOfComposer(): void
    {
        $named = array_map(
            static fn(array $words): string => self::operands($words, [])[0]
                ?? '',
            self::commandsOf('composer'),
        );

        self::assertNotSame([], $named);
        self::assertSame(
            [],
            array_values(array_diff(
                $named,
                self::scripts(),
                self::COMPOSER_COMMANDS,
            )),
        );
    }

    #[Test]
    public function namesOnlyCommandsOfNpm(): void
    {
        $named = array_map(
            static fn(array $words): string => self::operands($words, [])[0]
                ?? '',
            self::commandsOf('npm'),
        );

        self::assertNotSame([], $named);
        self::assertSame(
            [],
            array_values(array_diff($named, self::NPM_COMMANDS)),
        );
    }

    /**
     * no command has to select a profile,
     * so only the services show that the commands of Docker Compose are found
     */
    #[Test]
    public function namesOnlyServicesAndProfilesOfComposeYaml(): void
    {
        $services = [];
        $profiles = [];

        foreach (self::commandsOf('docker') as $words) {
            $call = self::dockerCall($words);
            $services = [...$services, ...$call['services']];
            $profiles = [...$profiles, ...$call['profiles']];
        }

        self::assertNotSame([], $services);
        self::assertSame(
            [],
            array_values(array_diff($services, self::composeServices())),
        );
        self::assertSame(
            [],
            array_values(array_diff($profiles, self::composeProfiles())),
        );
    }

    #[Test]
    public function runsOnlyHooksOfPreCommitConfig(): void
    {
        $hooks = [];

        foreach (self::commandsOf('pre-commit') as $words) {
            $operands = self::operands($words, self::PRE_COMMIT_VALUE_OPTIONS);
            self::assertSame('run', $operands[0] ?? null, implode(' ', $words));
            $hooks = [...$hooks, ...array_slice($operands, 1)];
        }

        self::assertNotSame([], $hooks);
        self::assertSame(
            [],
            array_values(array_diff($hooks, self::preCommitHooks())),
        );
    }

    /**
     * the commands of the program that the documentation and the recipes give,
     * each as its words, the name of the program first
     *
     * @return list<list<string>>
     */
    private static function commandsOf(string $program): array
    {
        return array_values(array_filter(
            self::commands(),
            static fn(array $words): bool => $words[0] === $program,
        ));
    }

    /**
     * every command that the documentation and the recipes give,
     * each as its words,
     * and what each command of Docker Compose runs in a container
     *
     * @return list<list<string>>
     */
    private static function commands(): array
    {
        $commands = [];

        foreach ([...self::fragments(), ...self::recipes()] as $fragment) {
            $words = self::words($fragment);

            while ($words !== [] && preg_match('/\A\w+=/', $words[0]) === 1) {
                array_shift($words);
            }

            while (
                count($words) > 1
                && in_array($words[0], self::PROGRAMS, true)
            ) {
                $commands[] = $words;
                $words = $words[0] === 'docker'
                    ? self::dockerCall($words)['containerCommand']
                    : [];
            }
        }

        return $commands;
    }

    /**
     * the services and the profiles that a command of Docker Compose names,
     * and the words of the command that it runs in a container.
     * the other commands of Docker name none of them
     *
     * @param list<string> $words
     *
     * @return array{
     *     services: list<string>,
     *     profiles: list<string>,
     *     containerCommand: list<string>,
     * }
     */
    private static function dockerCall(array $words): array
    {
        if (in_array($words[1] ?? '', self::DOCKER_COMMANDS, true)) {
            return [
                'services' => [],
                'profiles' => [],
                'containerCommand' => [],
            ];
        }

        self::assertSame('compose', $words[1] ?? null, implode(' ', $words));
        $profiles = [];
        $i = 2;

        while (str_starts_with($words[$i] ?? '', '-')) {
            if (in_array($words[$i], self::COMPOSE_VALUE_OPTIONS, true)) {
                if ($words[$i] === '--profile') {
                    $profiles[] = $words[$i + 1] ?? '';
                }

                $i++;
            } elseif (str_starts_with($words[$i], '--profile=')) {
                $profiles[] = substr($words[$i], strlen('--profile='));
            }

            $i++;
        }

        $command = $words[$i] ?? '';
        self::assertArrayHasKey(
            $command,
            self::COMPOSE_COMMAND_VALUE_OPTIONS,
            implode(' ', $words),
        );
        $operands = self::operands(
            array_slice($words, $i),
            self::COMPOSE_COMMAND_VALUE_OPTIONS[$command],
            in_array($command, self::COMPOSE_CONTAINER_COMMANDS, true),
        );

        if (!in_array($command, self::COMPOSE_CONTAINER_COMMANDS, true)) {
            return [
                'services' => $operands,
                'profiles' => $profiles,
                'containerCommand' => [],
            ];
        }

        self::assertNotSame([], $operands, implode(' ', $words));

        return [
            'services' => [$operands[0]],
            'profiles' => $profiles,
            'containerCommand' => array_slice($operands, 1),
        ];
    }

    /**
     * the words of the command that are no option and no value of one,
     * after its first word, the name of the program or of the command.
     * with `$stopsAtOperand`, every word after the first operand is one,
     * as the command that `docker compose run` takes after its service
     *
     * @param list<string> $words
     * @param list<string> $valueOptions the options that take the next word
     *
     * @return list<string>
     */
    private static function operands(
        array $words,
        array $valueOptions,
        bool $stopsAtOperand = false,
    ): array {
        $operands = [];
        $count = count($words);

        for ($i = 1; $i < $count; $i++) {
            $word = $words[$i];

            if ($word === '--files') {
                while (
                    $i + 1 < $count
                    && !str_starts_with($words[$i + 1], '-')
                ) {
                    $i++;
                }
            } elseif (str_starts_with($word, '-')) {
                if (in_array($word, $valueOptions, true)) {
                    $i++;
                }
            } else {
                $operands[] = $word;

                if ($stopsAtOperand) {
                    return [...$operands, ...array_slice($words, $i + 1)];
                }
            }
        }

        return $operands;
    }

    /**
     * the words of a command as a shell splits it,
     * with the quotes of a quoted word kept
     *
     * @return list<string>
     */
    private static function words(string $command): array
    {
        preg_match_all(
            '/(?:"[^"]*"|\'[^\']*\'|[^\s"\'])+/',
            $command,
            $matches,
        );

        return $matches[0];
    }

    /**
     * the code of the documentation: each code span,
     * and each line of a fenced or an indented code block,
     * with the lines that a `\` at its end joins
     *
     * @return list<string>
     */
    private static function fragments(): array
    {
        $fragments = [];

        foreach (self::documents() as $document) {
            $text = self::read($document);
            $text = (string) preg_replace('/\\\\\n[ \t]*/', ' ', $text);
            $prose = [];
            $isInFence = false;
            $isInIndentedBlock = false;
            $isAfterBlank = true;

            foreach (explode("\n", $text) as $line) {
                if (preg_match('/\A {0,3}(?:```|~~~)/', $line) === 1) {
                    $isInFence = !$isInFence;
                    $isAfterBlank = false;
                } elseif ($isInFence) {
                    $fragments[] = $line;
                } elseif (
                    str_starts_with($line, '    ')
                    && ($isAfterBlank || $isInIndentedBlock)
                ) {
                    $isInIndentedBlock = true;
                    $fragments[] = $line;
                } else {
                    $isAfterBlank = trim($line) === '';
                    $isInIndentedBlock = $isInIndentedBlock && $isAfterBlank;
                    $prose[] = $line;
                }
            }

            preg_match_all('/`([^`]+)`/', implode("\n", $prose), $matches);

            foreach ($matches[1] as $span) {
                $fragments[] = (string) preg_replace('/\s+/', ' ', $span);
            }
        }

        return $fragments;
    }

    /**
     * the documents of the repository, by their paths in it
     *
     * @return list<string>
     */
    private static function documents(): array
    {
        $records = glob(self::root() . 'documentation/decisions/*.md');
        self::assertIsArray($records);

        return [
            'README.md',
            'CONTRIBUTING.md',
            'readme.txt',
            ...array_map(
                static fn(string $path): string => substr(
                    $path,
                    strlen(self::root()),
                ),
                $records,
            ),
        ];
    }

    /**
     * the lines of the recipes of the `Makefile`
     * as make hands them to the shell:
     * each with the lines that a `\` at its end joins,
     * without the prefixes `@`, `-` and `+`,
     * and with the variables of the `Makefile` expanded.
     * a reference to a variable that the `Makefile` does not assign,
     * as `$(CURDIR)`, is left out, and `$(shell ...)` is kept
     *
     * @return list<string>
     */
    private static function recipes(): array
    {
        $joined = preg_replace(
            '/\\\\\n[ \t]*/',
            ' ',
            self::read('Makefile'),
        );
        $lines = explode("\n", (string) $joined);
        $variables = [];

        foreach ($lines as $line) {
            if (
                preg_match(
                    '/\A(?:export\h+)?([A-Z_]+)\h*[?:]?=\h*(.*)\z/',
                    $line,
                    $assignment,
                ) === 1
            ) {
                $variables[$assignment[1]] = $assignment[2];
            }
        }

        $recipes = [];

        foreach ($lines as $line) {
            if (str_starts_with($line, "\t")) {
                $recipes[] = self::expanded(ltrim($line, "\t@-+"), $variables);
            }
        }

        return $recipes;
    }

    /**
     * the text with each reference `$(NAME)` to a variable
     * replaced by its value, itself expanded, and each `$$` by `$`,
     * as make expands a line of a recipe
     *
     * @param array<string, string> $variables
     */
    private static function expanded(string $text, array $variables): string
    {
        $parts = explode('$$', $text);

        foreach ($parts as $i => $part) {
            $parts[$i] = (string) preg_replace_callback(
                '/\$\(([A-Z_]+)\)/',
                static fn(array $reference): string => self::expanded(
                    $variables[$reference[1]] ?? '',
                    $variables,
                ),
                $part,
            );
        }

        return implode('$', $parts);
    }

    /**
     * the targets of the rules of the `Makefile`,
     * without special targets such as `.PHONY`
     *
     * @return list<string>
     */
    private static function makefileTargets(): array
    {
        preg_match_all(
            '/^([a-z_][\w-]*)\h*:(?!=)/m',
            self::read('Makefile'),
            $matches,
        );

        return $matches[1];
    }

    /**
     * the names of the scripts of `composer.json`,
     * which Composer runs as commands of its own
     *
     * @return list<string>
     */
    private static function scripts(): array
    {
        $manifest = json_decode(
            self::read('composer.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['scripts'] ?? null);

        return array_map(strval(...), array_keys($manifest['scripts']));
    }

    /**
     * the keys of the mapping `services` of `environment/compose.yaml`,
     * which it writes as a block, two spaces in
     *
     * @return list<string>
     */
    private static function composeServices(): array
    {
        preg_match(
            '/^services:\n((?:(?: .*)?\n)*)/m',
            self::read('environment/compose.yaml'),
            $block,
        );
        preg_match_all('/^  ([\w.-]+):/m', $block[1] ?? '', $matches);

        return $matches[1];
    }

    /**
     * the profiles that the keys `profiles` of `environment/compose.yaml` list,
     * in a flow or a block sequence,
     * those of the fragments that services merge included
     *
     * @return list<string>
     */
    private static function composeProfiles(): array
    {
        $text = self::read('environment/compose.yaml');
        $profiles = [];
        preg_match_all('/^\s*profiles:\s*\[([^\]]*)\]/m', $text, $flows);

        foreach ($flows[1] as $flow) {
            $profiles = [
                ...$profiles,
                ...array_map(
                    static fn(string $item): string => trim($item, " \t\"'"),
                    explode(',', $flow),
                ),
            ];
        }

        preg_match_all(
            '/^([ \t]*)profiles:[ \t]*\n((?:\1[ \t]+- .*\n)+)/m',
            $text,
            $blocks,
        );

        foreach ($blocks[2] as $block) {
            preg_match_all('/- ["\']?([^\s"\']+)/', $block, $items);
            $profiles = [...$profiles, ...$items[1]];
        }

        return $profiles;
    }

    /**
     * the ids and the aliases of the hooks of `.pre-commit-config.yaml`,
     * either of which `pre-commit run` takes for a hook
     *
     * @return list<string>
     */
    private static function preCommitHooks(): array
    {
        preg_match_all(
            '/^\s*(?:- id|alias): (\S+)/m',
            self::read('.pre-commit-config.yaml'),
            $matches,
        );

        return $matches[1];
    }

    private static function read(string $path): string
    {
        $text = file_get_contents(self::root() . $path);
        self::assertIsString($text, $path);

        return $text;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2) . '/';
    }
}
