#!/bin/bash
# One queue worker and the scheduler. When either stops, the container stops and Docker starts it again.
set -u

# "default" first: sending orders matters more than evaluating prompts.
php /app/artisan queue:work --queue=default,evaluations --sleep=1 --timeout=900 --memory=96 &
queue=$!
php /app/artisan schedule:work --quiet &
schedule=$!

trap 'kill -TERM $queue $schedule 2>/dev/null; wait; exit 0' TERM INT
wait -n
kill -TERM $queue $schedule 2>/dev/null
wait
exit 1
