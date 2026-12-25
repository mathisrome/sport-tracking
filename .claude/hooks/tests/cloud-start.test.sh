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
    'compose config'*) echo '{"services":{"php":{"image":"app-php-dev"}}}' ;;
    *' -') cat >> "$DOCKER_LOG" ;;
esac
STUB
chmod +x "$tmp/bin/docker"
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

sed 's/ AS frankenphp_upstream$/ AS renamed/' "$root/Dockerfile" > "$tmp/repo/Dockerfile"
if start true >/dev/null 2>&1; then renamed=0; else renamed=1; fi
check "says so when the base stage is gone" test "$renamed" = 1

[ "$fails" -eq 0 ] || { echo "$fails failure(s)."; exit 1; }
