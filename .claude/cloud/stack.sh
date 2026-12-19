#!/bin/bash
# Dev stack in a Claude Code cloud session (Ubuntu VM, as root, network limited to some hosts).
# See "Cloud session" in docs/dev-environment.md.
#
#   stack.sh prepare   starts Docker, pulls and builds the images, fills the Composer cache: for the
#                      cloud environment's setup script, whose disk is kept from one session to the
#                      next (not the containers);
#   stack.sh up        the same, then installs vendor/ and starts the stack of the current checkout,
#                      returning once every service is healthy. Run again, it waits for a run in
#                      progress, then only redoes what is missing.
#
# What differs from a laptop: Docker has to be started, and the containers only reach the network
# through the session's proxy, which listens on 127.0.0.1, accepts HTTPS only and re-signs TLS with
# its own certificate. The proxy also refuses GitHub's API and release pages (403) for a repository
# that isn't the session's own: Composer's archives (api.github.com/.../zipball) don't come through,
# but git clones any public repository. So every package of composer.lock is fetched by git and put
# in Composer's cache, and Composer downloads nothing. The Dockerfile reads Symfony LSP's latest tag
# with git for the same reason. Nothing in the repository's Docker files changes for the cloud.
set -euo pipefail

mode=${1:-}
case "$mode" in prepare|up) ;; *) echo "Usage: $0 prepare|up" >&2; exit 1 ;; esac

here=$(cd "$(dirname "$0")" && pwd)
# The checkout of the current folder (a worktree runs its own stack), else this script's one.
top=$(git rev-parse --show-toplevel 2>/dev/null) && [ -f "$top/compose.yaml" ] \
    || top=$(git -C "$here" rev-parse --show-toplevel)
cd "$top"

cache=${SPORT_TRACKING_CLOUD_CACHE:-$HOME/.cache/sport-tracking-cloud}
mkdir -p "$cache/composer/files" "$HOME/.docker"
say() { echo "[cloud] $*"; }

# The build's base image is swapped for one that trusts the proxy (see build_base); compose reads
# this file through COMPOSE_FILE (set in the cloud environment, here otherwise). Until build_base
# writes it, it is empty, so that a docker compose command doesn't fail on a missing file.
cloud_compose=$HOME/cloud/compose.cloud.yaml
mkdir -p "$(dirname "$cloud_compose")"
[ -f "$cloud_compose" ] || echo 'services: {}' > "$cloud_compose"
export COMPOSE_FILE=${COMPOSE_FILE:-compose.yaml:compose.override.yaml:$cloud_compose}
case ":$COMPOSE_FILE:" in
    *":$cloud_compose:"*) ;;
    *) say "COMPOSE_FILE doesn't list $cloud_compose: the php image is built without the proxy's certificate." >&2 ;;
esac

# One run at a time: the second waits for the first. File descriptor 9 is closed for what runs in
# the background (9>&-): a process outliving the script would keep the lock.
exec 9> "$cache/lock"
flock -n 9 || { say "A run is in progress, waiting for it to end."; flock 9; }

proxy_ca=/root/.ccr/agent-proxy-ca.crt
ca_bundle=/root/.ccr/ca-bundle.crt
relay=172.17.0.1:3128

docker_started=
start_docker() {
    if ! docker info >/dev/null 2>&1; then
        say "Starting Docker."
        docker_started=1
        # The disk kept from one session to the next can hold the pid file of a gone dockerd.
        pgrep -x dockerd >/dev/null || rm -f /var/run/docker.pid
        setsid nohup dockerd > "$cache/dockerd.log" 2>&1 < /dev/null 9>&- &
        for _ in $(seq 1 60); do
            docker info >/dev/null 2>&1 && break
            sleep 1
        done
        docker info >/dev/null 2>&1 || { tail -n 20 "$cache/dockerd.log" >&2; say "Docker doesn't start." >&2; return 1; }
    fi
    # The containers reach the proxy through docker0: socat relays it there, and Docker hands
    # HTTPS_PROXY to every build and container.
    if [ -n "${HTTPS_PROXY:-}" ]; then
        if ! pgrep -f "socat TCP-LISTEN:${relay#*:}" >/dev/null; then
            setsid nohup socat "TCP-LISTEN:${relay#*:},bind=${relay%:*},fork,reuseaddr" "TCP:127.0.0.1:${HTTPS_PROXY##*:}" \
                > "$cache/socat.log" 2>&1 < /dev/null 9>&- &
        fi
        local config=$HOME/.docker/config.json
        [ -s "$config" ] || echo '{}' > "$config"
        jq --arg p "http://$relay" '.proxies.default += {httpsProxy: $p,
            noProxy: "localhost,127.0.0.1,php,database,mailer,host.docker.internal"}' "$config" > "$config.tmp"
        mv "$config.tmp" "$config"
    fi
}

stop_docker() {
    [ -n "$docker_started" ] || return 0
    pkill -x dockerd || return 0
    for _ in $(seq 1 30); do
        pgrep -x dockerd >/dev/null || return 0
        sleep 1
    done
}

# A package of composer.lock: archive of the locked commit, where Composer looks for it
# (<name>/<sha1 of the URL>.zip). A failure stops nothing: Composer will try by itself.
fetch_package() { # fetch_package <name> <archive URL> <commit>
    local name=$1 url=$2 ref=$3 file repo work
    file="$cache/composer/files/$name/$(printf %s "$url" | sha1sum | cut -d' ' -f1).zip"
    [ -s "$file" ] && return 0
    repo=$(printf %s "$url" | sed -nE 's#^https://api\.github\.com/repos/([^/]+/[^/]+)/zipball/.*#\1#p')
    [ -n "$repo" ] || return 0
    work=$(mktemp -d)
    if git init -q --bare "$work" \
        && GIT_TERMINAL_PROMPT=0 git -C "$work" fetch -q --depth 1 "https://github.com/$repo.git" "$ref" \
        && mkdir -p "$(dirname "$file")" \
        && git -C "$work" archive --format=zip --prefix=package/ -o "$file.part" "$ref"; then
        mv "$file.part" "$file"
    else
        echo "[cloud] $name: not fetched by git." >&2
    fi
    rm -rf "$work"
}

fill_composer_cache() {
    say "Composer packages."
    export cache
    export -f fetch_package
    jq -r '(.packages + .["packages-dev"])[] | select(.dist.type == "zip") | .name, .dist.url, .dist.reference' composer.lock \
        | xargs -P 8 -n 3 bash -c 'fetch_package "$@"' fetch_package || true
}

# Base of the php image: the Dockerfile's one, trusting the proxy's certificate and the session's
# full bundle (the containers' traffic goes through another TLS interception), reading Debian over
# HTTPS (the only protocol the proxy accepts) and sending pecl through the proxy (it ignores
# https_proxy). The Dockerfile doesn't change: compose swaps its base through $cloud_compose.
build_base() {
    [ -f "$proxy_ca" ] && [ -f "$ca_bundle" ] && [ -n "${HTTPS_PROXY:-}" ] || return 0
    local upstream inputs
    upstream=$(sed -nE 's/^FROM ([^ ]+) AS frankenphp_upstream$/\1/p' Dockerfile)
    # Rebuilt only when its inputs change: even from the cache, a rebuild gives the base a new id, and
    # the php image is then rebuilt from scratch (about 2 minutes).
    inputs=$(cat "$here/proxy-ca.Dockerfile" "$proxy_ca" "$ca_bundle" <(echo "$upstream $relay") | sha256sum | cut -d' ' -f1)
    if [ "$(docker image inspect -f '{{ index .Config.Labels "inputs" }}' sport-tracking-cloud-frankenphp 2>/dev/null)" != "$inputs" ]; then
        docker build -q --build-arg BASE="$upstream" --build-arg PROXY="http://$relay" --label inputs="$inputs" \
            -t sport-tracking-cloud-frankenphp -f "$here/proxy-ca.Dockerfile" "$(dirname "$proxy_ca")" >/dev/null || return 1
    fi
    cat > "$cloud_compose" <<YAML
# Written by .claude/cloud/stack.sh (cloud session): the php image builds on a base trusting the proxy.
services:
  php:
    build:
      additional_contexts:
        $upstream: docker-image://sport-tracking-cloud-frankenphp
  tailwind:
    build:
      additional_contexts:
        $upstream: docker-image://sport-tracking-cloud-frankenphp
YAML
}

prepare() {
    start_docker
    say "Images."
    docker compose -f compose.proxy.yaml pull -q --policy missing 9>&- &
    local proxy_pull=$!
    docker compose pull -q --ignore-buildable --ignore-pull-failures --policy missing 9>&- &
    local pull=$!
    fill_composer_cache 9>&- &
    local packages=$!
    # Even when nothing changed, the build asks Docker Hub: a refusal doesn't stop us from using the
    # image already there.
    { build_base && docker compose build -q php; } || {
        docker image inspect "$(docker compose config --images php)" >/dev/null 2>&1 || return 1
        say "Build failed: keeping the php image already there." >&2
    }
    # An image not pulled stops nothing here: docker compose up asks for it again, or fails saying so.
    wait "$pull" || say "Stack images: incomplete pull." >&2
    wait "$proxy_pull" || say "Reverse proxy images: incomplete pull." >&2
    wait "$packages"
}

fail() { # fail <message>: the stack's state and logs, then the message
    { docker compose ps -a; docker compose logs --tail 40 php; say "$1"; } >&2
    return 1
}

up() {
    # The php container runs as nonroot (uid 1000) and writes vendor/ and var/ in the mounted checkout;
    # git, run as root, then needs to be told the checkout is safe.
    git config --global --get-all safe.directory | grep -qxF "$top" || git config --global --add safe.directory "$top"
    chown -R 1000:1000 .
    docker compose -f compose.proxy.yaml up -d --quiet-pull

    if [ ! -f vendor/autoload.php ]; then
        say "Installing vendor/."
        chown -R 1000:1000 "$cache/composer"
        # Without the image's entrypoint, which would wait for the database.
        docker compose run --rm --no-deps -T --entrypoint docker-php-entrypoint \
            -v "$cache/composer/files:/tmp/composer-cache/files" -e COMPOSER_CACHE_DIR=/tmp/composer-cache php \
            composer install --prefer-dist --no-progress --no-interaction
    fi

    say "Starting the stack."
    docker compose up -d --wait --quiet-pull || { fail "The stack doesn't start."; return 1; }

    # A new stack's first Tailwind build downloads the binary: pages answer 500 until it is done.
    local host end=$((SECONDS + 300))
    host="$(docker compose config --format json | jq -r .name).localhost"
    until curl -fsS -o /dev/null --noproxy '*' --max-time 20 "http://$host/login" 2>/dev/null; do
        [ "$SECONDS" -lt "$end" ] || { fail "http://$host/login doesn't answer after 5 minutes."; return 1; }
        sleep 5
    done
    say "Ready: http://$host"
}

if [ "$mode" = up ]; then
    prepare
    up
else
    # The disk is copied after this script: stop the Docker started here and wait for it to finish
    # writing, even when the preparation fails.
    trap stop_docker EXIT
    prepare
fi
