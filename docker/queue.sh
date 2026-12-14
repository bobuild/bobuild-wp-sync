#!/usr/bin/env bash
# Process the Action Scheduler queue. WordPress cannot call its own site URL
# from inside this stack, so a run would otherwise stay pending.
export WP_CLI_PHP_ARGS="-d memory_limit=512M"
while true; do
	wp action-scheduler run --batch-size=5 --force || true
	sleep 5
done
