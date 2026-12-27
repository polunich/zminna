#!/bin/sh
#
# sets the network of the local site up on the first start,
# fills it at each start with environment/setup.php,
# then stays up for WP-CLI

set -eu

rm -f /tmp/started

# compose.yaml configures WordPress as a network from the start,
# so `wp site list` fails until its tables hold the network
if ! wp site list > /dev/null 2>&1; then
    wp core multisite-install --url="http://localhost:$SITE_PORT" \
        --title=zminna \
        --admin_user=admin --admin_password=password \
        --admin_email=admin@example.org --skip-email --skip-config
    wp rewrite structure '/%year%/%monthnum%/%day%/%postname%/'
fi

wp eval-file --use-include wp-content/environment/setup.php

touch /tmp/started
exec sleep infinity
