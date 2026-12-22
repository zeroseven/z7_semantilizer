#!/usr/bin/env bash
# Exports the environment of one TYPO3 test instance. Usage: source instance-environment.sh 12|13|14

case "${1:-}" in
  12) INSTANCE_CONSTRAINT='^12.4' ;;
  13) INSTANCE_CONSTRAINT='^13.4' ;;
  14) INSTANCE_CONSTRAINT='^14.3' ;;
  *) echo 'Choose TYPO3 12, 13 or 14.' >&2; return 2 2>/dev/null || exit 2 ;;
esac

export INSTANCE_MAJOR="$1"
export INSTANCE_CONSTRAINT
export INSTANCE_URL="https://v${INSTANCE_MAJOR}.${DDEV_SITENAME:-z7-semantilizer}.${DDEV_TLD:-ddev.site}/"
export TYPO3_PATH_APP="/var/www/html/v${INSTANCE_MAJOR}"
export TYPO3_PATH_ROOT="${TYPO3_PATH_APP}/public"
export TYPO3_DB_DBNAME="db_v${INSTANCE_MAJOR}"
export TYPO3_PROJECT_NAME="Semantilizer TYPO3 ${INSTANCE_MAJOR}"
export TYPO3_SERVER_TYPE=other
export COMPOSER_HOME="${TYPO3_PATH_APP}/.composer"
