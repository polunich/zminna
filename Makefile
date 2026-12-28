# the commands of the development of the plugin,
# each run in the containers of environment/compose.yaml,
# which docker compose finds only where a command names it.
# CONTRIBUTING.md, the workflow of the checks and the hooks of git
# run these targets, so that each command is written once, here.
# `make` alone lists them

SHELL = /bin/sh

COMPOSE = docker compose --file environment/compose.yaml

# a command that writes to the checkout runs as the user who owns it,
# so that what it writes stays that user's
RUN = $(COMPOSE) run --rm --user "$$(id -u):$$(id -g)"

# the lowest version of WordPress that the plugin requires,
# as the header of zminna.php names it
LOWEST_WORDPRESS = $(shell sed -n 's/^ \* requires at least: *//p' zminna.php)

# the version of the plugin, which the same header holds
PLUGIN_VERSION = $(shell sed -n 's/^ \* version: *//p' zminna.php)

# the commit after which check-messages checks the messages.
# an empty one checks every message of the history
export COMMITLINT_FROM ?= main

# the hooks of git run check-staged-files and check-message.
# the container sees the working tree and the git directory
# at the paths of the host,
# so that each path that git hands a hook names the same file inside it:
# the message of a commit, and in GIT_INDEX_FILE the temporary index
# of a commit of named paths
GIT_COMMON_DIRECTORY = $(shell git rev-parse --path-format=absolute --git-common-dir)
HOOK_RUN = $(COMPOSE) --progress quiet run --rm --no-deps --quiet-build -T \
	--user "$$(id -u):$$(id -g)" --volume '$(CURDIR):$(CURDIR)' \
	--volume '$(GIT_COMMON_DIRECTORY):$(GIT_COMMON_DIRECTORY)' \
	--workdir '$(CURDIR)' --env GIT_INDEX_FILE

.PHONY: help
help: ## lists the targets.
	@awk 'BEGIN { FS = ":.*## " } /^[a-z_-]+:.*## / { printf "%-20s %s\n", $$1, $$2 }' \
		$(MAKEFILE_LIST)

# a folder keeps its time when only the files below it change,
# so each recipe touches its folder:
# make then installs again only after the manifest or the lock changes
vendor: composer.json composer.lock ## installs the packages of composer.lock.
	$(RUN) php composer install --no-interaction
	touch $@

node_modules: package.json package-lock.json ## installs the packages of package-lock.json.
	$(RUN) php npm ci
	touch $@

# the workflow of the checks keeps the image of PHP between its runs,
# in the file that ARCHIVE names
.PHONY: image-save
image-save: ## builds the image of PHP and writes it to ARCHIVE.
	$(COMPOSE) build php
	docker save --output "$$ARCHIVE" "$$($(COMPOSE) config --images php)"

.PHONY: image-load
image-load: ## loads the image of PHP from ARCHIVE.
	docker load --input "$$ARCHIVE"

.PHONY: check-files
check-files: vendor node_modules ## checks every file with the hooks of .pre-commit-config.yaml.
	$(RUN) php pre-commit run --all-files

.PHONY: check-messages
check-messages: node_modules ## checks the messages of the commits after COMMITLINT_FROM.
	$(RUN) --env COMMITLINT_FROM php \
		pre-commit run --hook-stage manual commitlint-history

.PHONY: check-staged-files
check-staged-files: ## checks the staged files, as the hook pre-commit does.
	@$(HOOK_RUN) php pre-commit run --hook-stage pre-commit

.PHONY: check-message
check-message: ## checks the message in MESSAGE_FILE, as the hook commit-msg does.
	@$(HOOK_RUN) php pre-commit run --hook-stage commit-msg \
		--commit-msg-filename "$$MESSAGE_FILE"

.PHONY: test
test: vendor ## runs the unit tests.
	$(RUN) php composer test

.PHONY: test-tools
test-tools: vendor ## runs the tests of the rules of PHPStan.
	$(RUN) php composer test:tools

# the command of the service php runs the suite integration
# on the database that ZMINNA_TESTS_DB_HOST names, mysql by default
.PHONY: test-integration
test-integration: vendor databases ## runs the integration tests.
	$(COMPOSE) run --rm php

# the suite contract creates a database for each site that it runs
.PHONY: test-contract
test-contract: vendor databases ## runs the contract tests with the real translation plugins.
	$(COMPOSE) run --rm php \
		vendor/bin/phpunit --testsuite contract --cache-directory /tmp/phpunit

.PHONY: databases
databases: ## starts the databases of the integration and contract tests.
	$(COMPOSE) up --detach --wait mysql mariadb

# `git restore composer.json composer.lock`, then `make vendor`,
# return to the lock
.PHONY: lowest-wordpress
lowest-wordpress: ## puts the lowest WordPress that the plugin requires in place of the locked one.
	$(RUN) php composer require --dev --no-interaction -W \
		roots/wordpress-no-content:~$(LOWEST_WORDPRESS).0 \
		wp-phpunit/wp-phpunit:~$(LOWEST_WORDPRESS).0
	touch vendor

.PHONY: analyse
analyse: vendor ## analyses the types and the rules of the project with PHPStan.
	$(RUN) php composer analyse

.PHONY: style
style: vendor ## lists the deviations from the coding style.
	$(RUN) php composer style

.PHONY: style-fix
style-fix: vendor ## corrects the deviations from the coding style.
	$(RUN) php composer style:fix

.PHONY: openapi
openapi: vendor ## writes the OpenAPI contract of the REST API.
	$(RUN) php composer openapi

.PHONY: openapi-check
openapi-check: vendor ## compares the OpenAPI contract of the REST API with its declaration.
	$(RUN) php composer openapi:check

.PHONY: version
version: vendor ## writes the version in VERSION into the plugin and into the contract.
	$(RUN) php sh environment/set-version.sh . "$$VERSION"
	$(RUN) php composer openapi

.PHONY: check-tag
check-tag: ## compares the tag in TAG with the version of the plugin.
	@[ "$$TAG" = 'v$(PLUGIN_VERSION)' ] || { \
		echo "the tag \"$$TAG\" is not \"v$(PLUGIN_VERSION)\", the version of zminna.php" >&2; \
		exit 1; \
	}

# the containers mount a volume over vendor/ of the checkout,
# which they mount read-only, so that the folder has to be there
.PHONY: site
site: vendor ## starts the local site on the port of environment/.env.
	$(COMPOSE) up --wait

.PHONY: wp
wp: ## runs WP-CLI on the local site with the arguments in ARGS.
	$(COMPOSE) exec cli wp $(ARGS)

.PHONY: site-stop
site-stop: ## stops the local site.
	$(COMPOSE) stop

.PHONY: site-remove
site-remove: ## removes the local site with its database and its wp-content/.
	$(COMPOSE) down --volumes

.PHONY: plugin-check
plugin-check: ## checks the package with Plugin Check.
	$(COMPOSE) run --rm plugin-check

# a command with --profile plugin-check
# acts on the services without a profile as well,
# those of the local site, so the services are named
.PHONY: plugin-check-remove
plugin-check-remove: ## removes the site of Plugin Check with the package.
	$(COMPOSE) down --volumes package plugin-check-database plugin-check
