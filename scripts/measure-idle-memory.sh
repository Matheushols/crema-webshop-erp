#!/bin/sh
# T19: the running default profile uses less than 600 MB when idle.
# Takes the highest of six samples over a minute, because the scheduler starts a process every minute.
set -eu
cd "$(dirname "$0")/.."
containers=$(docker compose ps -q postgres shop worker erp)
[ "$(echo "$containers" | wc -w)" -eq 4 ] || { echo "Start the shop first: docker compose up -d --wait shop worker erp"; exit 1; }

highest=0
for sample in 1 2 3 4 5 6; do
    total=$(docker stats --no-stream --format '{{.MemUsage}}' $containers |
        awk '{ value = $1 + 0; if ($1 ~ /GiB/) value *= 1024; if ($1 ~ /KiB/) value /= 1024; sum += value } END { print int(sum + 0.5) }')
    echo "sample $sample: ${total} MiB"
    [ "$total" -gt "$highest" ] && highest=$total
    [ "$sample" -lt 6 ] && sleep 9
done
docker stats --no-stream --format 'table {{.Name}}\t{{.MemUsage}}' $containers
echo "Highest: ${highest} MiB, limit 572 MiB (600 MB)"
[ "$highest" -lt 572 ]
