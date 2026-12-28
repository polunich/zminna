<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Contract;

use PHPUnit\Framework\Assert;
use Polunich\Zminna\Tests\FileTree;
use Polunich\Zminna\Tests\Process;

/**
 * a WordPress of its own, in english, with zminna of the checkout
 * and one translation plugin as its active plugins:
 * PHP runs it in processes of its own,
 * as a web server and as a command line do,
 * so that the plugins load as on any site
 */
final class Site
{
    private const HARNESS = __DIR__ . '/Harness';
    private const HOST = 'example.org';

    private ?Server $server = null;

    /**
     * @param array<string, string> $environment what `wp-config.php` reads
     */
    private function __construct(
        private readonly string $directory,
        private readonly array $environment,
    ) {}

    /**
     * @param string $plugin the name of the plugin
     *        in the plugin directory of WordPress.org
     */
    public static function create(string $plugin): self
    {
        $directory = sys_get_temp_dir() . "/site-{$plugin}-" . getmypid();
        $site = new self($directory, [
            'ZMINNA_TESTS_CONTENT' => $directory,
            'ZMINNA_TESTS_DB_NAME' => 'contract_' . strtr($plugin, '-', '_'),
            'ZMINNA_TESTS_HOST' => self::HOST,
        ]);
        $links = [
            'mu-plugins' => self::HARNESS . '/mu-plugins',
            'themes/theme' => self::HARNESS . '/theme',
            'plugins/zminna' => dirname(__DIR__, 2),
            "plugins/{$plugin}" => getenv('ZMINNA_TESTS_PLUGINS')
                . "/{$plugin}",
        ];

        foreach (['', '/themes', '/plugins', '/languages'] as $child) {
            mkdir($directory . $child);
        }

        foreach ($links as $link => $target) {
            symlink($target, "{$directory}/{$link}");
        }

        copy(
            self::HARNESS . '/de_DE.l10n.php',
            "{$directory}/languages/de_DE.l10n.php",
        );
        $site->install($plugin);

        return $site;
    }

    /**
     * runs the body of a function in the dashboard
     * and gives what it returns, as JSON keeps it.
     * the functions of `Harness/content.php` are there for it
     */
    public function run(string $body): mixed
    {
        return $this->execute(self::HARNESS . '/dashboard.php', $body);
    }

    /**
     * the texts of the title and the paragraphs of the page, in order,
     * as a visitor sees them
     *
     * @param array<string, string> $headers
     *
     * @return list<string>
     */
    public function texts(string $path, array $headers = []): array
    {
        $this->server ??= Server::start(
            self::HARNESS . '/front-controller.php',
            $this->environment,
        );
        $lines = ['Host: ' . self::HOST];

        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        $response = fopen(
            "http://127.0.0.1:{$this->server->port}{$path}",
            'r',
            false,
            stream_context_create(['http' => [
                'header' => $lines,
                'follow_location' => 0,
                'ignore_errors' => true,
            ]]),
        );
        Assert::assertIsResource($response);
        $html = (string) stream_get_contents($response);
        $responseLines = stream_get_meta_data($response)['wrapper_data'] ?? [];
        Assert::assertIsArray($responseLines);
        Assert::assertContainsOnlyString($responseLines);
        Assert::assertSame(
            'HTTP/1.1 200 OK',
            $responseLines[0] ?? null,
            implode("\n", [...$responseLines, $html, $this->log()]),
        );

        return self::textsOf($html);
    }

    /**
     * the messages of PHP about zminna that the site has logged
     *
     * @return list<string>
     */
    public function messages(): array
    {
        $source = dirname(__DIR__, 2) . '/source/';

        return array_values(array_filter(
            explode("\n", $this->log()),
            static fn(string $line): bool => str_contains($line, $source)
                || str_contains($line, 'zminna_'),
        ));
    }

    public function remove(): void
    {
        $this->server?->stop();
        FileTree::remove($this->directory);
    }

    private function install(string $plugin): void
    {
        $this->execute(
            dirname(__DIR__) . '/Integration/Harness/wp-tests-config.php',
            <<<'PHP'
                $database = new mysqli(DB_HOST, DB_USER, DB_PASSWORD);
                $database->query('DROP DATABASE IF EXISTS ' . DB_NAME);
                $database->query('CREATE DATABASE ' . DB_NAME);
                PHP,
        );
        $this->execute(
            self::HARNESS . '/installation.php',
            <<<'PHP'
                wp_install('a site', 'admin', 'a@example.org', true);
                update_option('permalink_structure', '/%postname%/');
                PHP,
        );
        $this->run(<<<PHP
            \$files = array_keys(get_plugins('/{$plugin}'));
            \$result = activate_plugins([
                'zminna/zminna.php',
                '{$plugin}/' . \$files[0],
            ]);

            if (is_wp_error(\$result)) {
                throw new RuntimeException(\$result->get_error_message());
            }
            PHP);
    }

    /**
     * runs the body of a function after the script.
     * what the function returns goes to a file of its own,
     * apart from what the plugins print.
     * it gives null where the function ends the process,
     * as TranslatePress does with a redirect once it is active
     */
    private function execute(string $script, string $body): mixed
    {
        $resultFile = "{$this->directory}/result.json";
        $process = Process::run(
            [
                PHP_BINARY,
                '-r',
                <<<PHP
                    require '{$script}';
                    \$result = (static function (): mixed {
                        {$body}

                        return null;
                    })();
                    file_put_contents(
                        '{$resultFile}',
                        json_encode(\$result, JSON_THROW_ON_ERROR),
                    );
                    PHP,
            ],
            environment: $this->environment,
        );

        if ($process->exitCode !== 0) {
            throw new \RuntimeException(
                "{$script} ended with the code {$process->exitCode}: "
                    . $process->output . $process->errorOutput . $this->log(),
            );
        }

        if (!is_file($resultFile)) {
            return null;
        }

        $result = file_get_contents($resultFile);
        unlink($resultFile);

        return json_decode((string) $result, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * what PHP has logged, in the file that `wp-config.php` names
     */
    private function log(): string
    {
        $file = "{$this->directory}/debug.log";

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /**
     * @return list<string>
     */
    private static function textsOf(string $html): array
    {
        $document = new \DOMDocument();
        $usesInternalErrors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($usesInternalErrors);
        $elements = (new \DOMXPath($document))->query('//main/h1|//main/p');
        Assert::assertInstanceOf(\DOMNodeList::class, $elements);
        $texts = [];

        foreach ($elements as $element) {
            $texts[] = trim((string) $element->nodeValue);
        }

        return $texts;
    }
}
