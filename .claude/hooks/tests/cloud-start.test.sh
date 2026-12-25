#!/bin/sh
# Tests of .claude/bin/cloud-start, with a docker that only records its calls:
#   sh .claude/hooks/tests/cloud-start.test.sh
set -u

root=$(cd "$(dirname "$0")/../../.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
fails=0
check() { # check <what> <command…>
    what=$1; shift
    if "$@" >/dev/null 2>&1; then echo "ok   $what"; else echo "FAIL $what"; fails=$((fails + 1)); fi
}

mkdir -p "$tmp/bin" "$tmp/repo/.claude/bin"
cat > "$tmp/bin/docker" <<'STUB'
#!/bin/sh
echo "$*" >> "$DOCKER_LOG"
case "$*" in
    info) [ -z "${DOCKER_STOPPED:-}" ] || [ -f "$DOCKER_LOG.up" ] ;;
    'compose config'*) echo '{"services":{"php":{"image":"app-php-dev"}}}' ;;
    *' -') cat >> "$DOCKER_LOG" ;;
esac
STUB
# What starts Docker, faked too: dockerd makes `docker info` answer, rm only records (the real
# /var/run/docker.pid stays), pgrep finds a dockerd when DOCKERD_RUNS is set.
printf '#!/bin/sh\necho "dockerd" >> "$DOCKER_LOG"\ntouch "$DOCKER_LOG.up"\n' > "$tmp/bin/dockerd"
printf '#!/bin/sh\necho "rm $*" >> "$DOCKER_LOG"\n' > "$tmp/bin/rm"
printf '#!/bin/sh\n[ -n "${DOCKERD_RUNS:-}" ]\n' > "$tmp/bin/pgrep"
printf '#!/bin/sh\nexec "$@"\n' > "$tmp/bin/setsid"
printf '#!/bin/sh\nshift\nexec "$@"\n' > "$tmp/bin/timeout"
chmod +x "$tmp/bin/"*
cp "$root/.claude/bin/cloud-start" "$tmp/repo/.claude/bin/"
cp "$root/Dockerfile" "$tmp/repo/"
git init -q "$tmp/repo"
export DOCKER_LOG="$tmp/log" GIT_CONFIG_GLOBAL=/dev/null
: > "$DOCKER_LOG"
start() { CLAUDE_CODE_REMOTE=$1 PATH="$tmp/bin:$PATH" "$tmp/repo/.claude/bin/cloud-start"; }

check "refused outside a cloud session" sh -c "! CLAUDE_CODE_REMOTE= '$tmp/repo/.claude/bin/cloud-start'"
check "nothing asked of docker then" test ! -s "$DOCKER_LOG"

check "starts in a cloud session" start true
check "turns on the git hooks" test "$(git -C "$tmp/repo" config core.hooksPath)" = .githooks
check "swaps the Dockerfile's base image" \
    grep -qE -- '--build-context [^ ]*frankenphp:[^ ]+=docker-image://cloud-frankenphp' "$DOCKER_LOG"
check "gives compose's php image root" grep -qx 'build -q -t app-php-dev -' "$DOCKER_LOG"
check "starts the stack" grep -q '^compose up -d --wait' "$DOCKER_LOG"
check "leaves a running Docker alone" sh -c "! grep -qE '^(dockerd|rm)' '$DOCKER_LOG'"

export DOCKER_STOPPED=1
: > "$DOCKER_LOG"
check "starts Docker when it is stopped" start true
check "removes a leftover pid file first" \
    test "$(grep -E '^(dockerd|rm)' "$DOCKER_LOG" | tr '\n' ' ')" = 'rm -f /var/run/docker.pid dockerd '
: > "$DOCKER_LOG"
rm -f "$DOCKER_LOG.up"
DOCKERD_RUNS=1 start true >/dev/null 2>&1
check "keeps the pid file of a dockerd still starting" sh -c "! grep -q '^rm' '$DOCKER_LOG'"
unset DOCKER_STOPPED

sed 's/ AS frankenphp_upstream$/ AS renamed/' "$root/Dockerfile" > "$tmp/repo/Dockerfile"
if start true >/dev/null 2>&1; then renamed=0; else renamed=1; fi
check "says so when the base stage is gone" test "$renamed" = 1

[ "$fails" -eq 0 ] || { echo "$fails failure(s)."; exit 1; }
