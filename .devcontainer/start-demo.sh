#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
umask 077
demo_php="${PHP_BINARY:-php}"
if [ -n "${PHP_INI:-}" ]; then PHPRC="$PHP_INI"; export PHPRC; fi
CONCOURSE_DEMO_PORT="${CONCOURSE_DEMO_PORT:-8080}"
case "$CONCOURSE_DEMO_PORT" in ''|*[!0-9]*) echo 'Invalid demo port.' >&2; exit 1;; esac
CONCOURSE_DEMO_DIR="${CONCOURSE_DEMO_DIR:-$PWD/.openai/codespaces}"
mkdir -p "$CONCOURSE_DEMO_DIR"
CONCOURSE_CONFIG="$CONCOURSE_DEMO_DIR/local.php"
CONCOURSE_SQLITE_PATH="$CONCOURSE_DEMO_DIR/forum.sqlite"
if [ -z "${CONCOURSE_DEMO_URL:-}" ]; then
    if [ -n "${CODESPACE_NAME:-}" ]; then
        CONCOURSE_DEMO_URL="https://${CODESPACE_NAME}-${CONCOURSE_DEMO_PORT}.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
    else
        CONCOURSE_DEMO_URL="http://127.0.0.1:${CONCOURSE_DEMO_PORT}"
    fi
fi
CONCOURSE_DEMO_ENABLED=1
INSTALL_TOKEN="$("$demo_php" -r 'echo bin2hex(random_bytes(32));')"
SMTP_HOST= SMTP_USERNAME= SMTP_PASSWORD=
export CONCOURSE_CONFIG CONCOURSE_SQLITE_PATH CONCOURSE_DEMO_URL CONCOURSE_DEMO_ENABLED CONCOURSE_DEMO_PORT INSTALL_TOKEN SMTP_HOST SMTP_USERNAME SMTP_PASSWORD
"$demo_php" -r 'require "app/bootstrap.php"; require ".devcontainer/DemoRequest.php"; $url=ConcourseDemoRequest::validateUrl(getenv("CONCOURSE_DEMO_URL")); $path=dirname(getenv("CONCOURSE_CONFIG"))."/origin.txt"; $tmp=$path.".".bin2hex(random_bytes(6)).".tmp"; if(file_put_contents($tmp,$url,LOCK_EX)===false||!rename($tmp,$path))throw new RuntimeException("Cannot save demo address.");'
# Reopening the editor must not start a second worker or reset the database.
if "$demo_php" -r '$s=@fsockopen("127.0.0.1",(int)getenv("CONCOURSE_DEMO_PORT"),$e,$m,.2);exit($s?0:1);'; then
    echo "Port ${CONCOURSE_DEMO_PORT} is already listening. Open ${CONCOURSE_DEMO_URL}"
    exit 0
fi
if ! command -v setsid >/dev/null 2>&1; then
    echo 'The demo launcher requires setsid (included in the Codespaces image).' >&2
    exit 1
fi
# Detach from the lifecycle hook's process group as well as its terminal.
nohup setsid env -i PATH="$PATH" PHPRC="${PHPRC:-}" CONCOURSE_CONFIG="$CONCOURSE_CONFIG" CONCOURSE_SQLITE_PATH="$CONCOURSE_SQLITE_PATH" CONCOURSE_DEMO_URL="$CONCOURSE_DEMO_URL" CONCOURSE_DEMO_ENABLED=1 INSTALL_TOKEN="$INSTALL_TOKEN" SMTP_HOST= SMTP_USERNAME= SMTP_PASSWORD= "$demo_php" -d session.upload_progress.enabled=0 -d file_uploads=0 -d expose_php=0 -d memory_limit=256M -d post_max_size=16M -S "0.0.0.0:${CONCOURSE_DEMO_PORT}" -t public .devcontainer/demo-router.php > "$CONCOURSE_DEMO_DIR/server.log" 2>&1 < /dev/null &
echo "$!" > "$CONCOURSE_DEMO_DIR/server.pid"
if ! "$demo_php" -r 'for($i=0;$i<50;$i++){ $s=@fsockopen("127.0.0.1",(int)getenv("CONCOURSE_DEMO_PORT"),$e,$m,.1);if($s){fclose($s);exit(0);}usleep(100000);}exit(1);'; then
    echo 'The PHP demo did not start. Open .openai/codespaces/server.log in the file explorer for its startup error.' >&2
    exit 1
fi
echo "Concourse demo listening: ${CONCOURSE_DEMO_URL}"
echo 'In Codespaces, open Ports → Concourse forum demo → Open in Browser. Keep visibility Private.'
