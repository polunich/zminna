#!/bin/sh
#
# unpacks the plugins that the suite `contract` runs into <directory>.
# plugins.sha256 names the archive of each, with its version,
# and holds it to its sha256:
# a new version changes the name and the sum together.
# an archive comes from the plugin directory of WordPress.org
# and stays in <archives> for the next run
#
# usage: tests/Contract/Harness/unpack-plugins.sh <archives> <directory>

set -eu

sums=$(cd "$(dirname "$0")" && pwd)/plugins.sha256
archives=${1:?the directory of the archives is required}
directory=${2:?the directory of the plugins is required}

cd "$archives"
while read -r sum archive; do
    if ! echo "$sum  $archive" | sha256sum --check --status 2>/dev/null; then
        curl -fsSL -o "$archive" \
            "https://downloads.wordpress.org/plugin/$archive"
        echo "$sum  $archive" | sha256sum --check --quiet
    fi
    unzip -q "$archive" -d "$directory"
done < "$sums"
