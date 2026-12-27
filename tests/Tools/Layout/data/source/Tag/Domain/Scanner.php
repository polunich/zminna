<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain;

use WP_Post;

use function add_filter;

use const ABSPATH;

final class Scanner
{
    /**
     * @param \WP_Term $term
     */
    public function scan(WP_Post $post, object $term): string
    {
        add_filter('the_content', 'strlen');
        \apply_filters('the_title', '');
        acme_known();
        acme_unknown();
        $length = strlen('a') + mb_strlen('b') + count([]);
        $path = ABSPATH . \WP_CONTENT_DIR . ACME_KNOWN . PHP_EOL;
        $flags = [true, false, null, E_USER_WARNING, \PHP_INT_MAX];
        $objects = [new \DateTimeImmutable(), new \Acme_Known(), new Grammar()];
        $local = local();

        throw new \RuntimeException(
            $path . $length . count($flags) . count($objects) . $local,
        );
    }
}

function local(): string
{
    return __FUNCTION__ . __NAMESPACE__;
}
