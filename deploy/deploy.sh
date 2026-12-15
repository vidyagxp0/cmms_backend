#!/usr/bin/env bash
#
# CMMS backend deployment: makes a newly deployed release the one that is
# actually served, with no stale Laravel caches, PHP OPcache or queue workers
# left over from the previous release.
#
# Two modes:
#
#   In place (default). The code in APP_DIR has already been updated (git pull,
#   CI upload, FTP). Run this right after the update:
#       deploy/deploy.sh [--git-pull] [--migrate] [--health-url URL]
#
#   Atomic (recommended where the web server can point at a symlink). Each
#   release is built in its own directory and only goes live once ready:
#       deploy/deploy.sh --atomic --base /var/www/cmms-api --repo <git url> --ref main
#     Layout:  BASE/releases/<release-id>/   one directory per release
#              BASE/shared/.env              shared configuration (create once)
#              BASE/shared/storage/          shared logs, sessions, framework files
#              BASE/shared/public/uploads/   shared user uploads
#              BASE/current -> releases/<release-id>   web root: BASE/current/public
#     Roll back to the previous release:  deploy/deploy.sh --atomic --base DIR --rollback
#
# Order of operations (both modes):
#   1. new code + `composer install` are in place
#   2. RELEASE file written (release id = UTC timestamp + git commit)
#   3. config / route / event / view caches cleared, then `php artisan optimize`
#      rebuilds them from the new code. `optimize:clear` is NOT used: it also
#      runs `cache:clear`, which would flush the database cache store (rate
#      limiter counters, locks, queue restart signal).
#   4. approved migrations, only with --migrate
#   5. (atomic) `current` symlink switched in one rename
#   6. `php artisan queue:restart`: workers finish their current job and exit;
#      the process manager (supervisor/systemd) starts them on the new code
#   7. PHP runtime reloaded gracefully (php-fpm or Apache mod_php) so OPcache
#      with validate_timestamps=0 cannot keep serving the old code
#   8. health check: GET /up must return 200 with `X-App-Release: <new id>`,
#      which proves the runtime serving HTTP traffic runs the new code and
#      config. Atomic mode rolls back automatically if it fails.
#
# Never touched: user sessions, Sanctum tokens, the application cache store,
# queued jobs, uploaded files, .env, the database (except --migrate).
#
# Options:
#   --atomic                 atomic release mode (see above)
#   --base DIR               atomic: deployment base directory
#   --repo URL|PATH          atomic: git repository (default: origin of this checkout)
#   --ref REF                atomic: branch or tag to deploy (default: main)
#   --keep N                 atomic: releases to keep for rollback (default: 5)
#   --shared "PATHS"         atomic: shared paths (default: "storage public/uploads")
#   --rollback               atomic: switch back to the previous release
#   --app-dir DIR            in place: application directory (default: parent of deploy/)
#   --git-pull               in place: `git pull --ff-only` first (never resets local changes)
#   --migrate                run `php artisan migrate --force` (only for approved migrations)
#   --skip-composer          do not run composer install
#   --composer-flags "..."   default: --no-dev --no-interaction --prefer-dist --optimize-autoloader
#   --release-id ID          use this release id instead of <timestamp>-<commit>
#   --php BIN                PHP CLI binary (default: php)
#   --composer CMD           composer command (default: composer)
#   --php-reload "CMD"       command that gracefully reloads the PHP runtime serving HTTP
#                            (default: auto-detect php-fpm / Apache mod_php via systemd)
#   --no-php-reload          skip the reload (only safe with opcache.validate_timestamps=1)
#   --health-url URL         default: APP_URL from .env + /up
#   --health-timeout SEC     default: 60
#   --no-health-check        skip the HTTP health check (not recommended)
#
set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

MODE=inplace
APP_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
BASE=""
REPO=""
REF="main"
KEEP=5
SHARED_PATHS="storage public/uploads"
ROLLBACK=0
GIT_PULL=0
MIGRATE=0
SKIP_COMPOSER=0
COMPOSER_FLAGS="--no-dev --no-interaction --prefer-dist --optimize-autoloader"
RELEASE_ID=""
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_CMD="${COMPOSER_CMD:-composer}"
PHP_RELOAD_CMD="${PHP_RELOAD_CMD:-}"
NO_PHP_RELOAD=0
HEALTH_URL="${HEALTH_URL:-}"
HEALTH_TIMEOUT=60
NO_HEALTH_CHECK=0

while [ $# -gt 0 ]; do
    case "$1" in
        --atomic) MODE=atomic ;;
        --base) BASE="$2"; shift ;;
        --repo) REPO="$2"; shift ;;
        --ref) REF="$2"; shift ;;
        --keep) KEEP="$2"; shift ;;
        --shared) SHARED_PATHS="$2"; shift ;;
        --rollback) ROLLBACK=1 ;;
        --app-dir) APP_DIR="$(cd "$2" && pwd)"; shift ;;
        --git-pull) GIT_PULL=1 ;;
        --migrate) MIGRATE=1 ;;
        --skip-composer) SKIP_COMPOSER=1 ;;
        --composer-flags) COMPOSER_FLAGS="$2"; shift ;;
        --release-id) RELEASE_ID="$2"; shift ;;
        --php) PHP_BIN="$2"; shift ;;
        --composer) COMPOSER_CMD="$2"; shift ;;
        --php-reload) PHP_RELOAD_CMD="$2"; shift ;;
        --no-php-reload) NO_PHP_RELOAD=1 ;;
        --health-url) HEALTH_URL="$2"; shift ;;
        --health-timeout) HEALTH_TIMEOUT="$2"; shift ;;
        --no-health-check) NO_HEALTH_CHECK=1 ;;
        -h|--help) sed -n '2,/^set -Eeuo/p' "$0" | sed '$d; s/^# \{0,1\}//'; exit 0 ;;
        *) echo "Unknown option: $1 (see --help)" >&2; exit 2 ;;
    esac
    shift
done

log()  { printf '[deploy %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
warn() { printf '[deploy %s] WARNING: %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; }
die()  { printf '[deploy %s] FAILED: %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; exit 1; }

artisan() { local dir="$1"; shift; (cd "$dir" && "$PHP_BIN" artisan "$@" --no-interaction); }

valid_release_id() { [[ "$1" =~ ^[A-Za-z0-9._-]{1,64}$ ]]; }

make_release_id() {
    local dir="$1" sha
    sha="$(git -C "$dir" rev-parse --short=8 HEAD 2>/dev/null || true)"
    [ -n "$sha" ] || sha="$(od -An -N4 -tx1 /dev/urandom 2>/dev/null | tr -d ' \n' || echo nogit)"
    printf '%s-%s' "$(date -u +%Y%m%d%H%M%S)" "$sha"
}

# Written via rename so a request can never read a half-written file.
write_release_file() {
    local dir="$1" id="$2"
    printf '%s\n' "$id" > "$dir/RELEASE.tmp"
    mv -f "$dir/RELEASE.tmp" "$dir/RELEASE"
}

read_env_value() {
    local file="$1" key="$2"
    [ -f "$file" ] || return 0
    grep -E "^${key}=" "$file" | tail -n 1 | cut -d= -f2- | tr -d "\"'\r"
}

composer_install() {
    local dir="$1"
    if [ "$SKIP_COMPOSER" = 1 ]; then log "composer install skipped (--skip-composer)"; return; fi
    log "composer install $COMPOSER_FLAGS"
    # shellcheck disable=SC2086
    (cd "$dir" && $COMPOSER_CMD install $COMPOSER_FLAGS) || die "composer install failed"
}

# Remove every compiled artefact of the previous release, then build fresh ones.
rebuild_caches() {
    local dir="$1"
    log "clearing config, route, event and compiled view caches"
    artisan "$dir" config:clear
    artisan "$dir" route:clear
    artisan "$dir" event:clear
    artisan "$dir" view:clear
    artisan "$dir" clear-compiled
    if [ "$MIGRATE" = 1 ]; then
        log "running approved migrations"
        artisan "$dir" migrate --force || die "migrations failed"
    fi
    log "php artisan optimize (config, event, route and view caches from the new code)"
    artisan "$dir" optimize || die "php artisan optimize failed: the app now runs WITHOUT caches on the new code (slower, not stale). Fix the error and re-run."
}

restart_queue_workers() {
    local dir="$1"
    log "signalling queue workers to restart after their current job"
    artisan "$dir" queue:restart || warn "queue:restart failed: restart the queue workers manually"
}

sudo_prefix() { if [ "$(id -u 2>/dev/null || echo 0)" = 0 ]; then echo ""; else echo "sudo -n"; fi; }

# Gracefully reload whatever PHP runtime serves HTTP, so OPcache drops the old
# release. `opcache_reset()` from the CLI would NOT do this: the CLI has its own
# OPcache, separate from php-fpm's or Apache's.
reload_php_runtime() {
    if [ "$NO_PHP_RELOAD" = 1 ]; then
        warn "PHP runtime reload skipped (--no-php-reload): only safe with opcache.validate_timestamps=1"
        return 0
    fi
    if [ -n "$PHP_RELOAD_CMD" ]; then
        log "reloading PHP runtime: $PHP_RELOAD_CMD"
        bash -c "$PHP_RELOAD_CMD" || die "PHP runtime reload command failed"
        return 0
    fi
    local sudo reloaded=0 unit
    sudo="$(sudo_prefix)"
    if command -v systemctl >/dev/null 2>&1; then
        for unit in $(systemctl list-units --type=service --state=running --no-legend --plain 'php*-fpm*' 2>/dev/null | awk '{print $1}'); do
            log "reloading $unit (graceful: in-flight requests finish)"
            $sudo systemctl reload "$unit" || die "could not reload $unit (needs root or a sudoers rule for: systemctl reload $unit)"
            reloaded=1
        done
        if [ "$reloaded" = 0 ]; then
            for unit in apache2 httpd; do
                if systemctl is-active --quiet "$unit" 2>/dev/null; then
                    if { apachectl -M 2>/dev/null || apache2ctl -M 2>/dev/null || httpd -M 2>/dev/null; } | grep -qi 'php'; then
                        log "reloading $unit (Apache mod_php, graceful)"
                        $sudo systemctl reload "$unit" || die "could not reload $unit (needs root or a sudoers rule for: systemctl reload $unit)"
                        reloaded=1
                    fi
                fi
            done
        fi
    fi
    if [ "$reloaded" = 0 ]; then
        warn "no php-fpm or Apache mod_php service detected to reload. Pass --php-reload \"<command>\" for this server,"
        warn "or run PHP with opcache.validate_timestamps=1 and revalidate_freq=0. The health check below verifies the result."
    fi
}

# Proves the runtime that serves HTTP requests runs the new release.
health_check() {
    local expected="$1" env_file="$2" url headers status got deadline
    if [ "$NO_HEALTH_CHECK" = 1 ]; then warn "health check skipped (--no-health-check)"; return 0; fi
    url="$HEALTH_URL"
    if [ -z "$url" ]; then
        url="$(read_env_value "$env_file" APP_URL)"
        [ -n "$url" ] && url="${url%/}/up"
    fi
    if [ -z "$url" ]; then warn "no --health-url and no APP_URL: health check skipped"; return 0; fi
    command -v curl >/dev/null 2>&1 || { warn "curl not found: health check skipped"; return 0; }
    log "health check: $url must answer 200 with X-App-Release: $expected"
    deadline=$(( $(date +%s) + HEALTH_TIMEOUT ))
    while :; do
        headers="$(curl -sS -o /dev/null -D - --max-time 15 -H 'Cache-Control: no-cache' "$url" 2>/dev/null || true)"
        status="$(printf '%s' "$headers" | awk 'toupper($1) ~ /^HTTP/ {code=$2} END {print code}')"
        got="$(printf '%s' "$headers" | tr -d '\r' | awk -F': *' 'tolower($1)=="x-app-release" {print $2}' | tail -n 1)"
        if [ "$status" = 200 ] && [ "$got" = "$expected" ]; then
            log "health check passed (HTTP $status, release $got)"
            return 0
        fi
        if [ "$(date +%s)" -ge "$deadline" ]; then
            warn "health check failed: HTTP ${status:-none}, X-App-Release '${got:-missing}', expected '$expected'"
            [ "$status" = 200 ] && [ -n "$got" ] && warn "the web server's PHP is still running release '$got': its OPcache/workers were not reloaded"
            return 1
        fi
        sleep 2
    done
}

LOCK_DIR=""
CLEANUP_DIR=""
on_exit() {
    local code=$?
    if [ -n "$CLEANUP_DIR" ] && [ -d "$CLEANUP_DIR" ]; then
        warn "removing incomplete release $CLEANUP_DIR (it was never made live)"
        rm -rf "$CLEANUP_DIR"
    fi
    if [ -n "$LOCK_DIR" ]; then rmdir "$LOCK_DIR" 2>/dev/null || true; fi
    exit "$code"
}
trap on_exit EXIT
trap 'die "command failed at line $LINENO: $BASH_COMMAND"' ERR

acquire_lock() {
    LOCK_DIR="$1"
    mkdir "$LOCK_DIR" 2>/dev/null || { LOCK_DIR=""; die "another deployment is running (lock: $1). Remove it only if no deployment is running."; }
}

# ------------------------------------------------------------------ in place
deploy_in_place() {
    [ -f "$APP_DIR/artisan" ] || die "$APP_DIR is not a Laravel application"
    [ -f "$APP_DIR/.env" ] || die "$APP_DIR/.env is missing"
    acquire_lock "$APP_DIR/storage/framework/deploy.lock"
    log "in-place deployment of $APP_DIR"

    if [ "$GIT_PULL" = 1 ]; then
        log "git pull --ff-only"
        git -C "$APP_DIR" pull --ff-only || die "git pull --ff-only failed (local changes or diverged branch); nothing else was changed"
    fi
    composer_install "$APP_DIR"

    [ -n "$RELEASE_ID" ] || RELEASE_ID="$(make_release_id "$APP_DIR")"
    valid_release_id "$RELEASE_ID" || die "invalid release id '$RELEASE_ID'"
    write_release_file "$APP_DIR" "$RELEASE_ID"
    log "release $RELEASE_ID"

    rebuild_caches "$APP_DIR"
    restart_queue_workers "$APP_DIR"
    reload_php_runtime
    health_check "$RELEASE_ID" "$APP_DIR/.env" || die "release $RELEASE_ID is not being served. Fix the PHP runtime reload (see warnings) and re-run; nothing was rolled back."
    log "release $RELEASE_ID is live"
}

# ------------------------------------------------------------------ atomic
switch_current() {
    local target="$1"
    ln -sfn "releases/$target" "$BASE/.current.tmp"
    mv -Tf "$BASE/.current.tmp" "$BASE/current"
}

current_release() { [ -L "$BASE/current" ] && basename "$(readlink "$BASE/current")" || true; }

previous_release() {
    local cur="$1"
    { ls -1 "$BASE/releases" 2>/dev/null | grep -v '^\.' | sort | awk -v c="$cur" '$0 < c' | tail -n 1; } || true
}

activate() {
    local id="$1"
    restart_queue_workers "$BASE/current"
    reload_php_runtime
    health_check "$id" "$BASE/shared/.env"
}

link_shared() {
    local rel="$1" path
    ln -sfn "$BASE/shared/.env" "$rel/.env"
    for path in $SHARED_PATHS; do
        mkdir -p "$(dirname "$BASE/shared/$path")"
        if [ ! -e "$BASE/shared/$path" ]; then
            if [ -e "$rel/$path" ]; then cp -a "$rel/$path" "$BASE/shared/$path"; else mkdir -p "$BASE/shared/$path"; fi
        elif [ -d "$rel/$path" ]; then
            # Files that ship with the code (e.g. public/uploads/ReportLogo) are
            # refreshed; user files (unique generated names) are never deleted.
            cp -a "$rel/$path/." "$BASE/shared/$path/"
        fi
        rm -rf "${rel:?}/$path"
        mkdir -p "$(dirname "$rel/$path")"
        ln -sfn "$BASE/shared/$path" "$rel/$path"
    done
}

deploy_atomic() {
    [ -n "$BASE" ] || die "--atomic needs --base DIR"
    mkdir -p "$BASE/releases" "$BASE/shared"
    BASE="$(cd "$BASE" && pwd)"
    acquire_lock "$BASE/.deploy.lock"

    if [ "$ROLLBACK" = 1 ]; then
        local cur prev
        cur="$(current_release)"
        [ -n "$cur" ] || die "no current release"
        prev="$(previous_release "$cur")"
        [ -n "$prev" ] || die "no release older than $cur to roll back to"
        log "rolling back $cur -> $prev"
        switch_current "$prev"
        activate "$(cat "$BASE/releases/$prev/RELEASE")" || die "rollback switched to $prev but its health check failed"
        log "rolled back to $prev"
        return
    fi

    [ -f "$BASE/shared/.env" ] || die "$BASE/shared/.env is missing: create it once before the first deployment"
    [ -n "$REPO" ] || REPO="$(git -C "$APP_DIR" remote get-url origin 2>/dev/null || true)"
    [ -n "$REPO" ] || die "--repo is required"

    local incoming="$BASE/releases/.incoming-$$" rel prev
    CLEANUP_DIR="$incoming"
    log "cloning $REF"
    git clone --quiet --depth 1 --branch "$REF" "$REPO" "$incoming" || die "git clone of '$REF' failed"

    [ -n "$RELEASE_ID" ] || RELEASE_ID="$(make_release_id "$incoming")"
    valid_release_id "$RELEASE_ID" || die "invalid release id '$RELEASE_ID'"
    rel="$BASE/releases/$RELEASE_ID"
    [ ! -e "$rel" ] || die "release directory $rel already exists"
    mv "$incoming" "$rel"
    CLEANUP_DIR="$rel"
    log "release $RELEASE_ID in $rel"

    link_shared "$rel"
    composer_install "$rel"
    write_release_file "$rel" "$RELEASE_ID"
    rebuild_caches "$rel"

    prev="$(current_release)"
    log "switching current -> releases/$RELEASE_ID"
    switch_current "$RELEASE_ID"
    CLEANUP_DIR=""   # live now: never delete it automatically

    if ! activate "$RELEASE_ID"; then
        if [ -n "$prev" ] && [ -d "$BASE/releases/$prev" ]; then
            warn "rolling back to $prev"
            switch_current "$prev"
            activate "$(cat "$BASE/releases/$prev/RELEASE")" || warn "the previous release did not pass its health check either"
        fi
        die "release $RELEASE_ID failed its health check and was rolled back (its directory is kept for inspection)"
    fi

    local old
    for old in $({ ls -1 "$BASE/releases" | grep -v '^\.' | sort | head -n "-$KEEP"; } || true); do
        [ "$old" = "$RELEASE_ID" ] && continue
        log "removing old release $old"
        rm -rf "${BASE:?}/releases/$old"
    done
    log "release $RELEASE_ID is live"
}

if [ "$MODE" = atomic ]; then deploy_atomic; else
    [ "$ROLLBACK" = 0 ] || die "--rollback needs --atomic (in-place deployments roll back by deploying the previous commit)"
    deploy_in_place
fi
