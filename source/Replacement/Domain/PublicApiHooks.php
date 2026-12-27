<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

/**
 * the hooks of the public API, by name.
 * an add-on may start the name of a hook that it brings with `zminna_`,
 * so the start of a name tells nothing
 *
 * @internal
 */
final class PublicApiHooks
{
    private const NAMES = [
        'zminna_display_filters',
        'zminna_formatters',
        'zminna_interactivity_texts',
        'zminna_is_object_value_readable',
        'zminna_isolated_hooks',
        'zminna_keeps_tags',
        'zminna_locales',
        'zminna_page_locale',
        'zminna_register',
        'zminna_request_data',
        'zminna_rest_texts',
        'zminna_tag_unresolved',
        'zminna_text_attributes',
        'zminna_value_text',
        'zminna_values_changed',
    ];

    public static function contain(string $hookName): bool
    {
        return in_array($hookName, self::NAMES, true);
    }
}
