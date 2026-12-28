#!/bin/bash
# Evaluates a build prompt with the configured provider (AI_PROVIDER=ollama or anthropic, which costs money).
#   scripts/evaluate-live.sh payments-change 5
# The application asks for patches. This script, on the host, runs each one through the gate container,
# so the application never needs permission to start containers.
set -euo pipefail
cd "$(dirname "$0")/.."

[ $# -eq 2 ] || { echo "Usage: $0 <prompt key> <version>"; exit 64; }
live() { docker compose exec -T worker php artisan prompts:live "$@" </dev/null; }

work=$(mktemp -d)
run=
finish() {
    [ -z "$run" ] || live abort "$run" || true
    rm -rf "$work"
}
trap finish EXIT

docker compose build gate
started=$(live start "$1" --prompt-version="$2")
run=$(head -n 1 <<<"$started")
mapfile -t cases < <(tail -n +2 <<<"$started")

for case in "${cases[@]}"; do
    echo "== $case"
    live ask "$run" "$case" >"$work/change.patch"

    # Empty: the answer was not a patch, or it changes the gate and a person has to look at it.
    [ -s "$work/change.patch" ] || continue

    if docker compose run --rm -T gate patch <"$work/change.patch" >"$work/gate.log" 2>&1; then
        echo "   the gate passed"
        live result "$run" "$case" --passed
    else
        detail=$(grep -m 1 'FAILED' "$work/gate.log" | tr -s ' ' || tail -n 1 "$work/gate.log")
        echo "   $detail"
        live result "$run" "$case" --detail="${detail:0:200}"
    fi
done

live finish "$run"
run=
