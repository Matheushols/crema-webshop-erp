#!/bin/sh
# T02, T07 and the parallel half of T01, on a throwaway PostgreSQL.
set -u
cd "$(dirname "$0")/.."
compose="docker compose -f docker-compose.postgres-test.yml"
trap '$compose down --volumes >/dev/null 2>&1' EXIT
$compose run --rm --build test
