#!/bin/sh
# The quality gate: `composer gate`. Prints every failure, not only the first.
set -u
cd "$(dirname "$0")/.."

export SIMULATOR_PATH="${SIMULATOR_PATH:-$(cd ../erp-simulator 2>/dev/null && pwd || echo /simulator)}"
work=$(mktemp -d)
export ERP_TEST_DATABASE="$work/erp.sqlite"
simulator=
trap '[ -n "$simulator" ] && kill "$simulator" 2>/dev/null; rm -rf "$work"' EXIT

# /tmp is mounted noexec in the gate container, so the tools are started through php.
run() {
    name=$1
    shift
    if "$@" >"$work/$name.log" 2>&1; then echo ok >"$work/$name.result"; else echo failed >"$work/$name.result"; fi
}

start_simulator() {
    export ERP_DATABASE="$ERP_TEST_DATABASE" ERP_ROOT="$SIMULATOR_PATH" ERP_API_PORT=18090 ERP_CONSOLE_PORT=18091 \
        ERP_API_USER=SHOP_API ERP_API_PASSWORD=test-api ERP_CONSOLE_USER=console ERP_CONSOLE_PASSWORD=test-console
    php "$SIMULATOR_PATH/bin/erp" seed &&
        exec frankenphp run --config "$SIMULATOR_PATH/Caddyfile" --adapter caddyfile
}

start_simulator >"$work/simulator.log" 2>&1 &
simulator=$!
tries=0
until curl -fsS -o /dev/null http://127.0.0.1:18090/health 2>/dev/null; do
    tries=$((tries + 1))
    if [ "$tries" -gt 60 ]; then
        echo "The ERP simulator did not start:"
        cat "$work/simulator.log"
        exit 1
    fi
    sleep 0.5
done

run style php vendor/bin/pint --test &
style=$!
run types php vendor/bin/phpstan analyse --no-progress --memory-limit=768M &
types=$!
run boundaries php vendor/bin/deptrac analyse --no-progress --cache-file="$work/deptrac.cache" &
boundaries=$!
wait $style $types $boundaries

run behaviour php vendor/bin/pest --testsuite=Unit,Feature --colors=never &
behaviour=$!
# One simulator, so these two take turns.
run contract php vendor/bin/pest --testsuite=Contract --colors=never
run invariants php vendor/bin/pest --testsuite=Invariants --colors=never
wait $behaviour

status=0
for step in style types boundaries behaviour contract invariants; do
    result=$(cat "$work/$step.result" 2>/dev/null || echo failed)
    if [ "$result" = ok ]; then
        printf '%-11s passed   %s\n' "$step" "$(grep -E '^ *Tests:' "$work/$step.log" | sed 's/^ *//')"
    else
        status=1
        printf '\n%-11s FAILED\n' "$step"
        cat "$work/$step.log"
    fi
done
[ "$status" -eq 0 ] && echo "The gate passed." || echo "The gate failed."
exit "$status"
