<?php

declare(strict_types=1);

/*
 * turns each translation plugin active, by the name of the plugin,
 * in the order of the table of the README:
 * a closure declares that by which the plugin is found,
 * a function or a class in the global namespace,
 * which PHP keeps for the rest of the process,
 * or adds the filters that WPML answers
 */
return [
    'Polylang' => static function (): void {
        /** @return list<string> */
        function pll_languages_list(): array
        {
            return ['pl_PL'];
        }
    },
    'TranslatePress' => static function (): void {
        /** @return list<array{language_code: string}> */
        function trp_custom_language_switcher(): array
        {
            return [['language_code' => 'tr_TR']];
        }
    },
    'Bogo' => static function (): void {
        /** @return list<string> */
        function bogo_available_locales(): array
        {
            return ['bg_BG'];
        }
    },
    'WP Multilang' => static function (): void {
        /** @return array<string, array{translation: string}> */
        function wpm_get_languages(): array
        {
            return ['fi' => ['translation' => 'fi']];
        }
    },
    'WPGlobus' => static function (): void {
        final class WPGlobus
        {
            public static function Config(): object
            {
                return (object) ['enabled_locale' => ['el']];
            }
        }
    },
    'Weglot' => static function (): void {
        function weglot_get_current_language(): string
        {
            return 'en';
        }

        function weglot_get_original_language(): string
        {
            return 'en';
        }

        /** @return list<string> */
        function weglot_get_destination_languages(): array
        {
            return ['is'];
        }
    },
    'GTranslate' => static function (): void {
        final class GTranslate
        {
            public static function get_widget_code(): string
            {
                return '';
            }
        }
    },
    'WPML' => static function (): void {
        add_filter('wpml_current_language', static fn(): string => 'da');
        add_filter(
            'wpml_active_languages',
            static fn(): array => ['da' => ['default_locale' => 'da_DK']],
        );
    },
];
