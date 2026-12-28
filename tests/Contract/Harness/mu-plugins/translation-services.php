<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/translate-to-german.php';

/*
 * Weglot calls its service for a translation with the functions of cURL,
 * through the proxy that these constants of WordPress name:
 * `weglot-service.php` answers there in place of the service
 */
$weglotServicePort = get_option('weglot_service_port');

if (is_string($weglotServicePort)) {
    define('WP_PROXY_HOST', '127.0.0.1');
    define('WP_PROXY_PORT', $weglotServicePort);
}

/*
 * stands in for the service of Weglot
 * where Weglot asks it for the settings of a project
 */
add_filter(
    'pre_http_request',
    static fn(mixed $response, array $request, string $url): mixed
        => str_starts_with($url, 'https://api.weglot.com/project-settings') ? [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => [],
            'cookies' => [],
            'body' => wp_json_encode([
                'language_from' => 'en',
                'languages' => [['language_to' => 'de', 'enabled' => true]],
                'translation_engine' => 3,
                'allowed' => true,
                'excluded_paths' => [],
                'excluded_blocks' => [],
                'custom_settings' => [
                    'button_style' => [
                        'is_dropdown' => true,
                        'full_name' => true,
                        'with_name' => true,
                        'with_flags' => false,
                        'flag_type' => 'rectangle_mat',
                        'custom_css' => '',
                    ],
                ],
            ]),
        ] : $response,
    10,
    3,
);

/*
 * stands in for the service of Google that TranslatePress calls:
 * the names of its two languages, or the translations of the texts,
 * each of which a request holds in a parameter `q` of its own
 */
add_filter(
    'pre_http_request',
    static function (mixed $response, array $request, string $url): mixed {
        if (!str_starts_with($url, 'https://translation.googleapis.com/')) {
            return $response;
        }

        $body = $request['body'] ?? '';
        preg_match_all(
            '/(?:^|&)q=([^&]*)/',
            is_string($body) ? $body : '',
            $matches,
        );
        $data = str_contains($url, '/languages')
            ? ['languages' => [['language' => 'en'], ['language' => 'de']]]
            : ['translations' => array_map(
                static fn(string $text): array => [
                    'translatedText' => translateToGerman(rawurldecode($text)),
                ],
                $matches[1],
            )];

        return [
            'response' => ['code' => 200, 'message' => 'OK'],
            'headers' => [],
            'cookies' => [],
            'body' => wp_json_encode(['data' => $data]),
        ];
    },
    10,
    3,
);
