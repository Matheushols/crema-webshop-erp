#!/bin/bash
# Entry point of the gate container.
#   gate              check /source
#   gate patch        read a patch from standard input, apply it to a copy of /source and check that
#   gate postgres     only the tests that need PostgreSQL locks
set -euo pipefail

mode=${1:-check}
export HOME=/tmp XDG_CONFIG_HOME=/tmp/config XDG_DATA_HOME=/tmp/data COMPOSER_HOME=/tmp/composer SIMULATOR_PATH=/simulator
work=/tmp/shop
mkdir -p "$work"

# /source is read-only and is never changed. Secrets and local state stay out of the copy.
tar -C /source --exclude=./vendor --exclude='./.env*' --exclude=./storage --exclude=./bootstrap/cache -cf - . | tar -C "$work" -xf -
cp -r /app/vendor "$work/vendor"
mkdir -p "$work"/storage/{logs,framework/{cache/data,sessions,views,testing}} "$work"/bootstrap/cache
cd "$work"

if ! cmp -s composer.lock /app/composer.lock; then
    echo "composer.lock changed since this image was built. Run again with --build."
    exit 1
fi
composer dump-autoload --quiet --no-scripts
php artisan package:discover --quiet

case "$mode" in
    check) ;;
    patch)
        cat >/tmp/change.patch
        php artisan gate:inspect-patch </tmp/change.patch
        # Patches name their files from the repository root. This copy is the shop folder.
        if grep -qE '^diff --git a/shop/' /tmp/change.patch; then strip=2; else strip=1; fi
        git apply --whitespace=nowarn "-p$strip" /tmp/change.patch
        composer dump-autoload --quiet --no-scripts
        ;;
    postgres)
        exec php vendor/bin/pest --testsuite=Concurrency --colors=never
        ;;
    *)
        echo "Unknown mode: $mode"
        exit 64
        ;;
esac

exec sh docker/checks.sh
