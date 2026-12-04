#!/usr/bin/env bash
# Runs the test suites. Usage: Build/Scripts/run-tests.sh [unit]
set -Eeuo pipefail

suite="${1:-unit}"
php_bin="${PHP_BIN:-php}"

case "$suite" in
  unit)
    "$php_bin" .Build/bin/phpunit -c Build/phpunit/UnitTests.xml "${@:2}"
    ;;
  *)
    echo "Usage: $0 [unit]" >&2
    exit 2
    ;;
esac
