#!/bin/sh
# Container entry point (Railway). Environment switches:
#   RUN_MIGRATIONS=1  run "php artisan migrate --force" before starting (default 1; a failure is logged, not fatal)
#   RUN_SCHEDULER=1   also run the scheduler (push at 07:30, prediction check, token cleanup) in this container
#                     Use it when you have only ONE Railway service. If you run a second service with
#                     "php artisan schedule:work", leave it 0 here so jobs do not run twice.
#   PHP_CLI_SERVER_WORKERS  parallel PHP workers for artisan serve (default 4)
cd /var/www/html || exit 1

if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
    php artisan migrate --force || echo "WARNING: migrate failed, starting anyway" >&2
fi

if [ "${RUN_SCHEDULER:-0}" = "1" ]; then
    php artisan schedule:work >> storage/logs/scheduler.log 2>&1 &
fi

export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php artisan serve --host=0.0.0.0 --port=8080
