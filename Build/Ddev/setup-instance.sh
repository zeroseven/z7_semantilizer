#!/usr/bin/env bash
# Installs or updates one TYPO3 test instance inside the DDEV web container. Existing data is kept.
set -Eeuo pipefail

[[ "${IS_DDEV_PROJECT:-}" == "true" ]] || { echo 'Run this script inside DDEV (ddev setup).' >&2; exit 2; }
source /var/www/html/Build/Ddev/instance-environment.sh "${1:-}"

mkdir -p "$TYPO3_PATH_APP"
cd "$TYPO3_PATH_APP"

if [[ ! -f composer.json ]]; then
  if [[ -n "$(ls -A)" ]]; then
    echo "Refusing to initialize the non-empty directory $TYPO3_PATH_APP without composer.json." >&2
    exit 2
  fi
  php /var/www/html/Build/Ddev/create-instance-manifest.php > composer.json
fi

# TYPO3 12.4 is in ELTS: use the ELTS repository if credentials exist, otherwise allow the public (vulnerable)
# 12.4 releases. This is a local test instance only.
if [[ "$INSTANCE_MAJOR" == "12" && -f /var/www/html/auth.json ]]; then
  mkdir -p .composer && ln -sfn /var/www/html/auth.json .composer/auth.json
  composer config repositories.typo3-elts composer https://elts.typo3.com
fi

composer update --no-interaction --no-progress

if [[ ! -f config/system/settings.php ]]; then
  vendor/bin/typo3 setup --no-interaction --create-site="$INSTANCE_URL" --server-type=other \
    --driver=mysqli --host=db --port=3306 --dbname="$TYPO3_DB_DBNAME" --username=db --password=db \
    --admin-username="$TYPO3_SETUP_ADMIN_USERNAME" --admin-user-password="$TYPO3_SETUP_ADMIN_PASSWORD" \
    --admin-email="$TYPO3_SETUP_ADMIN_EMAIL" --project-name="$TYPO3_PROJECT_NAME"
fi

ln -sfn /var/www/html/Build/Ddev/additional.php config/system/additional.php
vendor/bin/typo3 extension:setup
php /var/www/html/Build/Ddev/seed-instance.php
vendor/bin/typo3 cache:flush

echo "TYPO3 ${INSTANCE_MAJOR} ready: ${INSTANCE_URL} (backend: ${INSTANCE_URL}typo3/, admin / ${TYPO3_SETUP_ADMIN_PASSWORD})"
