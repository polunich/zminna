<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Presentation\Hook;

use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * names the header of the request that carries the locale of the page
 * in the header `Vary` of each response, as RFC 9110 asks
 * of a server that selects a response by a header of the request,
 * so that a cache keeps the page of each locale apart
 *
 * @internal
 */
final readonly class VaryHeaderCallbacks
{
    /**
     * @param list<HeaderTranslationPlugin> $plugins
     */
    public function __construct(
        private array $plugins,
        private ExtensionCalls $extensionCalls,
    ) {}

    public function addHooks(): void
    {
        GuardedCallback::add('wp_headers', $this->pageHeaders(...));
        GuardedCallback::add('rest_post_dispatch', $this->restResponse(...));
    }

    /**
     * the headers of a page; a value that is no array is left as it is
     */
    private function pageHeaders(mixed $headers): mixed
    {
        return is_array($headers) ? $this->varied($headers) : $headers;
    }

    /**
     * the response of the REST API, with its headers as those of a page
     */
    private function restResponse(mixed $response): mixed
    {
        if ($response instanceof \WP_HTTP_Response) {
            $response->set_headers($this->varied($response->get_headers()));
        }

        return $response;
    }

    /**
     * the headers, with each header of the locale added to `Vary`
     * that it does not name already, whatever the case of the letters;
     * a `Vary` that names every header by `*` is left as it is
     *
     * @param array<mixed> $headers
     *
     * @return array<mixed>
     */
    private function varied(array $headers): array
    {
        $name = self::varyName($headers);
        $fields = self::fields($headers[$name] ?? null);

        if (in_array('*', $fields, true)) {
            return $headers;
        }

        $named = array_map(strtolower(...), $fields);
        $missing = array_filter(
            $this->localeHeaders(),
            static fn(string $header): bool
                => !in_array(strtolower($header), $named, true),
        );

        if ($missing !== []) {
            $headers[$name] = implode(', ', [...$fields, ...$missing]);
        }

        return $headers;
    }

    /**
     * the headers from which the active plugins take the locale
     *
     * @return list<string>
     */
    private function localeHeaders(): array
    {
        $headers = [];

        foreach ($this->plugins as $plugin) {
            if ($this->extensionCalls->make($plugin->isActive(...))) {
                $headers[] = $plugin->localeHeader();
            }
        }

        return $headers;
    }

    /**
     * the name of `Vary` in the case that the headers write it in,
     * or `Vary` where they do not hold it
     *
     * @param array<mixed> $headers
     */
    private static function varyName(array $headers): string
    {
        foreach (array_keys($headers) as $name) {
            if (is_string($name) && strcasecmp($name, 'Vary') === 0) {
                return $name;
            }
        }

        return 'Vary';
    }

    /**
     * the fields that a value of `Vary` names;
     * none for a value that is no text
     *
     * @return list<string>
     */
    private static function fields(mixed $value): array
    {
        if (!is_string($value)) {
            return [];
        }

        $fields = array_map(trim(...), explode(',', $value));

        return array_values(array_filter(
            $fields,
            static fn(string $field): bool => $field !== '',
        ));
    }
}
