#!/bin/sh
set -eu
php-fpm --nodaemonize &
php_pid=$!
nginx -g 'daemon off;' &
nginx_pid=$!
stop() {
    kill "$php_pid" "$nginx_pid" 2>/dev/null || true
    wait "$php_pid" "$nginx_pid" 2>/dev/null || true
}
trap stop EXIT
trap 'exit 0' TERM INT
while kill -0 "$php_pid" 2>/dev/null && kill -0 "$nginx_pid" 2>/dev/null; do
    sleep 1
done
exit 1
