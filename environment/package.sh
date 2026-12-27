#!/bin/sh
#
# writes the package into the directory <target>:
# the index, as git archive exports it,
# without the entries that .gitattributes marks export-ignore,
# and the packages that it ships with the autoloader of Composer,
# as environment/install-dependencies.sh adds them.
# the tree is written from a copy of the index
# into a temporary object directory:
# git write-tree stores its cache of trees in the index it reads,
# and the container runs as root,
# so the repository gains no object and no file of another owner
#
# usage: environment/package.sh <target>

set -eu

target=$1
objects=$(mktemp -d)
trap 'rm -rf "$objects"' EXIT
trap 'exit 2' HUP INT TERM

cp "$(git rev-parse --path-format=absolute --git-path index)" "$objects/index"
GIT_ALTERNATE_OBJECT_DIRECTORIES=$(git rev-parse --path-format=absolute --git-path objects)
GIT_INDEX_FILE=$objects/index
GIT_OBJECT_DIRECTORY=$objects
export GIT_ALTERNATE_OBJECT_DIRECTORIES GIT_INDEX_FILE GIT_OBJECT_DIRECTORY
tree=$(git write-tree)
git archive --format=tar -o "$objects/package.tar" "$tree"

# a site that mounts the target sees a new package
# only when the directory stays and its contents change
mkdir -p "$target"
find "$target" -mindepth 1 -maxdepth 1 -exec rm -rf {} +
tar -xf "$objects/package.tar" -C "$target"
sh "$(dirname "$0")/install-dependencies.sh" "$target"
