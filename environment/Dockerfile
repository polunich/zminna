# PHP with what the tests and the checks need:
# mysqli for the database class of WordPress,
# intl with the data of ICU for the built-in formatters,
# mbstring for PHPUnit, which the image of PHP 8.6 does not build in,
# Composer, Strauss, git, Node.js with npm,
# and pre-commit with the programs that its hooks run.
# each image is pinned by its digest.
# Dependabot updates the images that the FROM lines name,
# so each version of PHP that PHP_VERSION picks
# and each program that comes from another image has a stage of its own
ARG PHP_VERSION=8.3

FROM php:8.3.38-cli@sha256:19b402dd653a148ab6f93d2d7e001d17dab084563d6236c357539e105947e6be AS php-8.3
FROM php:8.6.1-cli@sha256:a0db6ef9e38b73a8f87ea30c1797bbb7425f4213488c98d43a25d989916b0a50 AS php-8.6
FROM composer:2.11.4@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM node:26.15.1-trixie-slim@sha256:a74d637856659a6f5bb7e8e815a0c9c0be1901711ae0d0279c1e8a53e8d0c27e AS node
FROM ghcr.io/editorconfig-checker/editorconfig-checker:4.1.0@sha256:497e2ac9684b4e4655b354931d2564b41444be894ec3b657e3df6e4d1fb69fe5 AS editorconfig-checker
FROM lycheeverse/lychee:0.24.2@sha256:e2d19e57cf6ab037026f20b8e449a1f30d9d7f81eef4194763aab2eab20bd28d AS lychee

FROM php-${PHP_VERSION}

RUN apt-get update \
    && apt-get install -y --no-install-recommends git libicu-dev python3 python3-venv unzip \
    && docker-php-ext-install intl mysqli \
    && if ! php -m | grep -qx mbstring; then \
        apt-get install -y --no-install-recommends libonig-dev \
        && docker-php-ext-install mbstring; \
    fi \
    && rm -rf /var/lib/apt/lists/*

# two folders of settings, one of which `PHP_INI_SCAN_DIR` names:
# `intl-1` loads every extension of the image,
# and `intl-0` all but intl, which a host may leave out
RUN ln -s conf.d /usr/local/etc/php/intl-1 \
    && cp -R /usr/local/etc/php/conf.d /usr/local/etc/php/intl-0 \
    && rm /usr/local/etc/php/intl-0/docker-php-ext-intl.ini

COPY --from=composer /usr/bin/composer /usr/bin/composer

# Strauss, which prefixes the namespaces of the packages
# that the plugin ships (install-dependencies.sh),
# as the PHAR of its release, held to its sha256.
# no image carries it, so Dependabot does not update it:
# a new version changes the address and the sum together
RUN curl -fsSL -o /usr/local/lib/strauss.phar \
        https://github.com/BrianHenryIE/strauss/releases/download/0.32.0/strauss.phar \
    && echo '9315eda6276c0dc1bf4f485109762346e240c52ca874fde600876d132a061a93  /usr/local/lib/strauss.phar' \
        | sha256sum -c -

# Node.js and npm, which install the programs of package-lock.json
# that hooks of pre-commit run
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

COPY --from=editorconfig-checker /usr/bin/editorconfig-checker /usr/local/bin/editorconfig-checker
COPY --from=lychee /usr/local/bin/lychee /usr/local/bin/lychee

# pre-commit with every library that it loads,
# each held to a sha256 of requirements.txt,
# and from built distributions alone,
# so that no package runs code of its own to install
COPY requirements.txt /opt/pre-commit/requirements.txt
RUN python3 -m venv /opt/pre-commit \
    && /opt/pre-commit/bin/pip install --no-cache-dir --require-hashes \
        --only-binary :all: -r /opt/pre-commit/requirements.txt \
    && ln -s /opt/pre-commit/bin/pre-commit /usr/local/bin/pre-commit

# volumes hold the caches of Composer, npm and pre-commit
# and the archives of the translation plugins of the contract tests,
# each writable by the user of the checkout that runs the container.
# a container that runs as root reads the checkout of another owner,
# which git refuses unless it is a safe directory
ENV COMPOSER_HOME=/composer \
    npm_config_cache=/npm \
    PRE_COMMIT_HOME=/pre-commit \
    ZMINNA_TESTS_ARCHIVES=/translation-plugins
RUN mkdir -m 1777 /composer /npm /pre-commit /translation-plugins \
    && git config --system --add safe.directory /app
