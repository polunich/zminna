#!/bin/sh
#
# installs into <directory>, a copy of the package,
# the packages that the plugin ships, under the prefix of namespaces
# that the configuration of Strauss in composer.json names,
# so that a plugin that ships another version of them loads its own.
# Strauss copies the packages into vendor-prefixed/,
# rewrites the names of their classes in source/
# and deletes them from vendor/;
# the class map of the copy then takes vendor-prefixed/ in,
# so that the one autoloader of Composer loads them.
# the autoloader holds no package of development,
# and its class map is authoritative,
# so that a name outside it is never looked for on the file system.
# with the composer.lock of the checkout,
# Composer installs the versions that it lists
# without resolving the requirements; the copy keeps no lock
#
# STRAUSS names the PHAR of Strauss,
# by default the one of the image of the tools (environment/Dockerfile)
#
# usage: environment/install-dependencies.sh <directory>

set -eu

directory=$1
strauss=${STRAUSS:-/usr/local/lib/strauss.phar}

cp "$(dirname "$0")/../composer.lock" "$directory/composer.lock"
trap 'rm -f "$directory/composer.lock"' EXIT
trap 'exit 2' HUP INT TERM
composer install --working-dir="$directory" --no-dev \
    --no-interaction --no-progress

# Strauss reads the composer.json of the directory that it runs in
(cd "$directory" && php "$strauss" --silent)

php -r '
    $file = $argv[1];
    $manifest = json_decode(
        (string) file_get_contents($file),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    $manifest["autoload"]["classmap"][] = "vendor-prefixed";
    file_put_contents(
        $file,
        json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            . "\n",
    );
' "$directory/composer.json"
composer dump-autoload --working-dir="$directory" --no-dev \
    --classmap-authoritative --no-interaction

# the launchers of the commands of the deleted packages
rm -rf "$directory/vendor/bin"
