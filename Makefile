# The tasks of journal. They need only Docker.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
TEST := docker compose -f compose.test.yaml

.PHONY: test lint check

test: ## Behat and PHPUnit on their own (compose.test.yaml: a PostgreSQL; no platform needed)
	$(TEST) build -q journal-test
	$(TEST) run --rm --no-TTY journal-test sh -c 'composer install -q --no-progress && vendor/bin/behat --strict && vendor/bin/phpunit'; \
	status=$$?; $(TEST) down -v >/dev/null 2>&1; exit $$status

lint: ## PHPStan and PHPCS
	$(TEST) build -q journal-test
	$(TEST) run --rm --no-TTY --no-deps journal-test sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint
