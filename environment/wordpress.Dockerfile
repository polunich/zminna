# the WordPress of the local site and of Plugin Check,
# the version of roots/wordpress-no-content in composer.lock.
# its files stay in the image,
# and the local site keeps only wp-content/ in a volume,
# so that an update of the image updates the site.
# each image is pinned by its digest, and Dependabot updates it
FROM wordpress:7.2.0-php8.3-apache@sha256:8d801e7fb2d029f6c8c98c64e342bd20aff3e35eb0f7a6bb9b7cb303d126bfa4 AS wordpress

WORKDIR /usr/src/wordpress

# Apache serves the files from here,
# and WordPress reads its configuration from the environment of the container
RUN find /etc/apache2 -name '*.conf' -type f -exec sed -ri \
        -e "s!/var/www/html!$PWD!g" -e "s!Directory /var/www/!Directory $PWD!g" {} + \
    && ln -s wp-config-docker.php wp-config.php

COPY network.htaccess .htaccess

# WP-CLI with the same files.
# it runs as the user that owns them in the Debian image of WordPress, 33,
# and not as the 82 of its own Alpine image,
# so that it may write what the site keeps
FROM wordpress:cli-2.12.0-php8.3@sha256:fc50189ac8d3256891d0d964f8d80cf62189eb6262f53c7fd8bfc40debd71029 AS cli

COPY --from=wordpress --chown=33:33 /usr/src/wordpress /usr/src/wordpress

WORKDIR /usr/src/wordpress

USER 33:33
