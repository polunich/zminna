#!/bin/sh
#
# writes <version> into <directory>, which holds the files of the plugin:
# into the header of zminna.php, where the plugin itself reads it,
# and into the stable tag of readme.txt,
# which the plugin directory of WordPress.org reads.
# a version that it refuses, and a file without its field,
# leave both files as they are
#
# usage: environment/set-version.sh <directory> <version>

set -eu

directory=$1
version=$2

# WordPress compares the versions of a plugin
# with version_compare() of PHP,
# which orders these pre-releases as Semantic Versioning does,
# but takes 1.0.0-preview.1 for a later version than 1.0.0
number='(0|[1-9][0-9]*)'
form="$number\.$number\.$number(-(alpha|beta|rc)\.$number)?"
if ! printf '%s\n' "$version" | grep -Eqx "$form"; then
    echo "\"$version\" is not X.Y.Z, X.Y.Z-alpha.N, X.Y.Z-beta.N or X.Y.Z-rc.N" >&2
    exit 1
fi

header=$directory/zminna.php
readme=$directory/readme.txt
grep -q '^ \* version: ' "$header" \
    || { echo "$header has no line \" * version: \"" >&2; exit 1; }
grep -q '^stable tag: ' "$readme" \
    || { echo "$readme has no line \"stable tag: \"" >&2; exit 1; }
sed -i "s/^\( \* version: \).*/\1$version/" "$header"
sed -i "s/^\(stable tag: \).*/\1$version/" "$readme"
