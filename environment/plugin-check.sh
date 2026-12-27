#!/bin/sh
#
# installs a site on an empty database
# and checks the package on it with Plugin Check.
# exits 1 on any finding, a warning included

set -eu

wp core install --url=http://localhost --title=zminna --admin_user=admin \
    --admin_password=password --admin_email=admin@example.org --skip-email
# Plugin Check 2.2.0 from its release on GitHub,
# held to the sha256 that the release publishes for the archive
archive=$(mktemp -d)/plugin-check.zip
curl -fsSL -o "$archive" \
    https://github.com/WordPress/plugin-check/releases/download/2.2.0/plugin-check.zip
php -r 'exit(hash_file("sha256", $argv[1]) === $argv[2] ? 0 : 1);' "$archive" \
    2d50af35b0d49411286dd348339bf6151eb08a388e8ecc4c951f2bc315463d07 \
    || { echo "plugin-check.zip does not match its sha256" >&2; exit 1; }
wp plugin install "$archive" --force --activate
wp plugin activate zminna

result=$(mktemp)
# Plugin Check exits 0 whatever it finds,
# and prints this line only when it finds neither an error nor a warning
wp plugin check zminna --require=./wp-content/plugins/plugin-check/cli.php \
    | tee "$result"
grep -qx 'Success: Checks complete. No errors found.' "$result"
