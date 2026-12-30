<?php

declare(strict_types=1);

use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/*
 * the site shows the meta values that the tests store
 * and sends no mail
 */
add_action('init', static function (): void {
    foreach (['price', 'status'] as $key) {
        register_post_meta('post', $key, [
            'type' => 'string',
            'single' => true,
            'show_in_rest' => true,
        ]);
    }
});
add_filter('pre_wp_mail', '__return_true');

/*
 * GTranslate lists no locales, so the site adds the German one
 */
add_filter('zminna_locales', static fn(array $locales): array
    => class_exists('GTranslate', false)
        ? [...$locales, new SiteLocale(
            Locale::fromIdentifier('de'),
            isTranslatedByWordPress: false,
        )]
        : $locales);
