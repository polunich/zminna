# contributing

## environment

Docker Engine 25.0 or later with Compose 2.35 or later, GNU make and git are all the host needs: the
local site, the tests, the analysis, the style, the checks and Plugin Check run in the containers of
`environment/compose.yaml`, through the targets of the `Makefile`; `make` alone lists them. a
command of Docker Compose that no target runs names the file with `--file environment/compose.yaml`,
since Compose looks for it only in the working folder and those above it. the container `php` holds
PHP, Composer, Node.js with npm, git, pre-commit and the extensions of PHP that the tests need, on
PHP 8.3, or on PHP 8.6 where `PHP_VERSION` is `8.6`. a target that writes to the checkout runs its
command there as the user who owns it, so that what it writes stays that user's.

`make vendor` installs the packages of `composer.lock`, and `make node_modules` those of
`package-lock.json`. a target that needs them installs them first, where the manifest or the lock
changed after the last install, but for `check-staged-files` and `check-message`, the targets of the
git hooks, which install nothing:

    make vendor

## checks

`.pre-commit-config.yaml` holds the mechanical rules of this repository, which pre-commit runs on
the files of a commit:

- text is ASCII: tab, LF and the bytes 0x20 to 0x7E, `composer.lock` and the JSONPath Compliance Test
  Suite in `tests/` aside;
- text follows `.editorconfig`, as editorconfig-checker reads it: LF line endings, no trailing
  whitespace, a newline at the end of the file, and lines of at most 100 characters, but in the
  files that it exempts, such as those of Markdown and PHP, which the next rules measure;
- Markdown, as markdownlint reads it, has lines of at most 100 characters, except those whose excess
  holds no space, such as a URL, and no raw HTML, so that every link is Markdown. it goes in files
  named `*.md`;
- each link of Markdown to a file names a file of the tree, as lychee checks it without the
  network;
- the decision records in `documentation/decisions/` are named `NNNN-title-with-dashes.md`, are
  not executable, and hold a title, then the sections `context`, `decision`, `status` and
  `consequences`, in this order;
- PHP parses, as PHP Parallel Lint reads it. a line of PHP longer than the 80 characters that PER
  Coding Style 3.1 recommends (section 2.3) gets a warning of PHP_CodeSniffer, which leaves the exit
  status alone, since PER sets no hard limit;
- each class of PHP lies where the PSR-4 mapping of `composer.json` places it, and no class is
  declared twice, as `composer dump-autoload --strict-psr --strict-ambiguous` checks them;
- a commit message follows Conventional Commits, as commitlint reads it with
  `@commitlint/config-conventional`, with a title of at most 71 characters, a blank line after it,
  and ASCII text.

`make check-files` runs them on every file, in the container `php`. its image holds
editorconfig-checker and lychee, `make vendor` installs PHP Parallel Lint and PHP_CodeSniffer, and
`make node_modules` installs markdownlint-cli2 and commitlint, the versions of `package-lock.json`:

    make check-files

install the hooks once per clone:

    git config core.hooksPath .githooks

the hooks run pre-commit in the container `php` through the targets `check-staged-files` and
`check-message`. the pre-commit hook checks the staged files: pre-commit puts the unstaged changes
aside while its hooks run. the commit-msg hook checks the proposed message without the lines that
start with `#` and the diff of `git commit -v`, which git drops from a message written in its
editor.

before a merge, check the messages of the commits after `main`, every line of them included;
`COMMITLINT_FROM` names another commit to check after:

    make check-messages

## tests

`make test` runs the unit tests:

    make test

the integration tests run WordPress 7.2, a package of `composer.lock`, on MySQL or MariaDB, each on
a memory file system, so that every start begins empty. `make test-integration` starts both
databases with `make databases`, then runs the tests on MySQL, or on the database that
`ZMINNA_TESTS_DB_HOST` names, on a network of sites where `WP_MULTISITE` is `1`, and on a PHP
without the extension intl, which a host may leave out, where `ZMINNA_TESTS_INTL` is `0`:

    make test-integration
    make test-integration ZMINNA_TESTS_DB_HOST=mariadb
    make test-integration WP_MULTISITE=1
    make test-integration ZMINNA_TESTS_INTL=0

`PHP_VERSION=8.6` picks PHP 8.6 for any of the tests, those of the rules of `tools/` among them:

    make test PHP_VERSION=8.6
    make test-tools PHP_VERSION=8.6

the contract tests check what zminna expects of the translation plugins and no documentation of them
promises: each of the seven free ones runs on a site of its own, whose pages a web server of PHP
serves, on MySQL or on the database that `ZMINNA_TESTS_DB_HOST` names. stand-ins of the project
answer for the translation services that Weglot and TranslatePress call:

    make test-contract

WPML is paid, so no contract test runs it: the integration tests check its integration against
stand-ins made after its documentation and its code.

`tests/Contract/Harness/plugins.sha256` pins the version of each plugin and the sha256 of its
archive, which the first run downloads from WordPress.org and a volume keeps. for a new version of a
plugin, change the name of its archive there together with the sum. a test that then fails shows
what the plugin does in another way: change its integration, and with it the stand-ins of the
integration tests.

the integration tests run on the lowest version of WordPress that zminna requires, the one that
`requires at least` of `zminna.php` names, once `make lowest-wordpress` has put its packages in
place of those of the lock; restoring the two files and installing again returns to the lock:

    make lowest-wordpress
    make test-integration
    git restore composer.json composer.lock
    make vendor

## local site

`make site` starts a network of WordPress 7.2, the WordPress of `composer.lock`, on PHP 8.3 at
`http://localhost:<port>`, with the port that `environment/.env` holds and with zminna active on the
network; the administrator logs in as `admin` with the password `password`. the checkout is mounted
as `wp-content/plugins/zminna`, with the autoloader of Composer that the container `autoloader`
installs at each start, without the packages of development, in place of its `vendor/`. the files of
WordPress stay in the image of `environment/wordpress.Dockerfile`, read-only, so that the site runs
the version that the image pins; a volume keeps `wp-content/` with the plugins, the themes and the
uploads that a developer adds. `make wp` runs WP-CLI on the network with the arguments that `ARGS`
holds, `make site-stop` stops it, and `make site-remove` removes it with its database and its
`wp-content/`.

    make site
    make wp ARGS="site list"
    make site-stop
    make site-remove

the container `cli` runs `environment/start.sh` at each start: on the first, it installs the
network; on each, `environment/setup.php` activates zminna and has `environment/LocalNetwork.php`
write on the main site and on the site `/dogs/` the posts that show the tags: the built-in sources
and the source `petstore/pet` of `environment/mu-plugins/`, which reads the Petstore of the
container `petstore`, whose image `swaggerapi/petstore3` is built for amd64 alone. `cli` then stays
up for WP-CLI. the network keeps the address that it is installed with, so another port in
`environment/.env` takes effect after `make site-remove`: the next start installs the network again.

## package

the package of a release is what `environment/package.sh` writes: the index as `git archive` exports
it, without the entries that `.gitattributes` marks `export-ignore`, and the packages that the
plugin ships, `polunich/wp-jsonapi`, `psr/container` and `psr/log`, which
`environment/install-dependencies.sh` installs. Strauss, with the configuration under
`extra.strauss` of `composer.json`, moves them into `vendor-prefixed/` under the namespace
`Polunich\Zminna\Vendor\` and rewrites their names in `source/`, so that a plugin that ships another
version of them loads its own. the checkout and the local site load them without the prefix.

## version

the header of `zminna.php` holds the version of the plugin, since WordPress reads it there as text.
the contract of the REST API takes it from the header, and `make version` writes it into the header
and the `stable tag` of `readme.txt`, then writes the contract again. the changelog of `readme.txt`
has a section for each version, written by hand:

    make version VERSION=1.2.3

a version is `X.Y.Z`, or `X.Y.Z-alpha.N`, `X.Y.Z-beta.N` or `X.Y.Z-rc.N` before its release:
WordPress orders these pre-releases as Semantic Versioning does, but takes `1.0.0-preview.1` for a
later version than `1.0.0`, so that no site would update from it.

a release is a tag on `main`, `v` and the version. `make check-tag` compares the two:

    make check-tag TAG=v1.2.3

## Plugin Check

`make plugin-check` checks the [package](#package) with Plugin Check 2.2.0, the tool of the plugin
directory of WordPress.org, on a site of its own with the WordPress of `composer.lock`. the package
is written from the index, so a change is checked once it is staged. the check fails on any finding,
a warning included. its database stays up after it, until `make plugin-check-remove` removes the
services of the check with the volume of the package.

    make plugin-check
    make plugin-check-remove

## static analysis

`make analyse` runs PHPStan with `phpstan.dist.neon`: the types at level 10, the rules of the
project in `tools/`, and each use of what a package, or the lowest PHP or WordPress that zminna
supports, marks deprecated: the analysis reads those versions and sees nothing that a later one
deprecates. it runs with 512M of memory, which an analysis with a cold cache needs. its cache lies
in `.phpstan.cache/`. the rules of `tools/` have tests of their own:

    make analyse
    make test-tools

the fixtures of these tests, in `tests/Tools/<area>/data/`, break the rules on purpose and stand
outside PSR-4: the classmap of `composer.json` loads them, with an entry for each folder. PHPStan
reads the functions and the constants of the fixtures from the same classmap and takes each path as
it is, so an entry names its folder, without a wildcard.

## contract of the REST API

`documentation/openapi.json` is the OpenAPI contract of the routes that `RestApi::define()`
declares, as the command line of `polunich/wp-jsonapi` writes it. `make openapi` writes it again
after a change of a route, and `make openapi-check` fails where the file differs from the
declaration. the integration tests check each response that they serve against the file.

    make openapi
    make openapi-check

## style

`make style` lists the deviations from PER Coding Style that PHP CS Fixer finds, with the diff that
corrects each, and the control structures that PHP_CodeSniffer finds without a blank line around
them; `make style-fix` corrects both. a blank line separates a control structure from the statement
before it and from the one after it, but where the structure is the first or the last statement of
its block, as the sniff `BlockControlStructureSpacing` of Slevomat Coding Standard checks it with
the settings of `phpcs.xml.dist`. the `use` statements of a file stand in alphabetical order, and
each of them is used. PHP CS Fixer comes from its package `php-cs-fixer/shim`, a PHAR:
the dependencies of `friendsofphp/php-cs-fixer` would join the autoloader of the tests and the
analysis, and a polyfill among them would define a function of a later PHP and hide a call that PHP
8.3 cannot run. the check runs on PHP 8.3, the lowest version that zminna supports, as PHP CS Fixer
recommends:

    make style

the rules of PHPStan in `tools/Style/` check what PHP CS Fixer does not correct.

## continuous integration

`.github/workflows/checks.yml` runs the checks and the tests of this guide on GitHub Actions, for
each pull request and each push to `main`. its commands are targets of the `Makefile`, so that a
developer repeats a run on the host. a check that this guide adds or drops is added to the workflow
or dropped from it in the same commit. `.github/workflows/release-tag.yml` runs `make check-tag` on
each tag that starts with `v`.

## changes

`main` is the one long-lived branch. each change comes through a short-lived branch that another
author reviews; its author merges it into `main` by fast-forward and deletes the branch.

the code of `source/` is grouped by module, each named by the noun of its concept in the singular:
`Tag`, `Placeholder`, `Locale`, `Source`, `Replacement`, and `Shared`, which holds what the
operations of the others share, such as the report of a wrong use; within a module by layer; and
within a layer by concept. `Domain` holds the rules and the values of the subject; `Application` the
services that apply them and the interfaces through which these reach what lies outside the plugin;
`Presentation` the hooks and the handlers of the routes through which WordPress calls the services;
`Infrastructure` the code that works with WordPress for them, as the implementations of those
interfaces. `Domain` and `Application` call no WordPress function, so that they can be tested
without it; `Presentation` calls those that add a hook or shape a response, and reads the data of
WordPress through the interfaces of `Application`. the code of `Infrastructure` that learns of a
change through a hook of another plugin adds its callback through `HookCallbacks`. a layer names the
layers below it, of its own module and of the modules below it, and of another module only `Domain`
and `Application`, but of `Shared` its own layer as well. `phpstan.dist.neon` lists the modules and
the layers, and the rules of `tools/Layout/` check them.

a namespace inside a layer holds the classes of one concept, such as `HookCall` or `JsonPath` in
`Replacement\Domain`, and takes the name of the concept, never that of a kind of class, such as
`Interfaces`. in `Presentation` it is the interface of the plugin that the classes serve: `Hook` for
the hooks of WordPress and `RestApi` for the routes. what several namespaces of a layer need stands
in the layer itself, and so does a class whose concept has no other. no two namespaces depend on
each other, directly or around a circle, which `NamespaceCycleRule` checks. a class that grows into
several gets a namespace of its concept for them, and a part of a concept that stands on its own a
namespace inside that of the concept, such as `JsonPath\QueryArgument` for the value in which a
query selects. a test stands in the namespace of the class that it tests, and a test double in that
of the interface that it stands in for.

`LocaleComposition.php`, `SourceComposition.php` and `ReplacementComposition.php` each build the
objects of their module, the last one those of `Placeholder` as well. `CompositionRoot.php` joins
the three, adds the hooks and registers the routes that `RestApi.php` declares.

each call of a source, a formatter or a translation plugin goes through `ExtensionCalls`, so that a
text which such code renders meanwhile has its values. `IsolatedSource` makes those of a source,
`IsolatedFormatter` those of a formatter, and `Plugins` and `VaryHeaderCallbacks` those of a
translation plugin.

a decision that is expensive, large in scale or risky for the plugin, such as one on its structure,
its public API or its dependencies, gets a record in `documentation/decisions/`, laid out as
[Michael Nygard](https://cognitect.com/blog/2011/11/15/documenting-architecture-decisions) lays
a record out: its context, the decision, its status and its consequences. its status is accepted;
a record that a later one reverses keeps its text, and its status becomes superseded, with a link
to the record that replaces it. a decision on one unit of code is stated in a comment of that unit.

the subject of a comment is the code beside it, never the plugin: "reports each entry that is no
display filter", not "zminna reports each entry". what the plugin brings is built-in, and what other
code registers is custom. the documentation names zminna where a sentence tells it from WordPress,
from another plugin or from a source.
