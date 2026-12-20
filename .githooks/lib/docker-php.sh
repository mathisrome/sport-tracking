# shellcheck shell=sh disable=SC2034,SC2154 # sourced: top comes from the caller, the variables it sets go back to it
# Picks how to run a command in the php container for the folder "$top" (a clone or a git worktree).
# To be sourced after setting top; sets docker_php_mode, docker_php_how and docker_php.
#
# - exec: the checkout's own stack runs, and its php container mounts "$top" on /app (the main
#   checkout, or a worktree running its own stack: each checkout is its own compose project, named
#   after its folder);
# - sub: "$top" is a worktree under the main checkout (.claude/worktrees/<name>) whose own stack is
#   stopped, and the main checkout's php container runs: it mounts the main checkout on /app, so the
#   worktree is /app/.claude/worktrees/<name> there, and the command runs in that folder (exec -w);
# - run: "$top" is another worktree no running container mounts: a throwaway container
#   (docker compose run) mounts it, without starting the other services nor going through the image's
#   entrypoint (which would run composer install and the dev database's migrations);
# - none: no container mounts "$top" and it isn't a worktree (the main checkout, stack stopped).
#   docker_php_other is then the folder the running container mounts, or empty.
#
# The exec and sub modes run the checkout's own vendor/ (vendor/bin/…, relative to "$top").
# docker_php_how is how to say it to a human: "exec", "exec -w <dir>" or "run --rm --no-deps".

docker_php_mode=none
docker_php_other=""
docker_php_workdir=/app

# _docker_php_mount <project dir>: the host folder its running php container mounts on /app, if any.
_docker_php_mount() {
    _id=$(docker compose --project-directory "$1" ps -q --status running php 2>/dev/null) || return 0
    [ -n "$_id" ] || return 0
    docker inspect -f '{{range .Mounts}}{{if eq .Destination "/app"}}{{.Source}}{{end}}{{end}}' "$_id" 2>/dev/null || true
}
_docker_php_same() { [ -n "$1" ] && [ "$(cd "$1" 2>/dev/null && pwd -P)" = "$(cd "$2" && pwd -P)" ]; }

_docker_php_main=$(cd "$(git -C "$top" rev-parse --path-format=absolute --git-common-dir)/.." && pwd -P)
_docker_php_top=$(cd "$top" && pwd -P)
_docker_php_src=$(_docker_php_mount "$top")
if _docker_php_same "$_docker_php_src" "$top"; then
    docker_php_mode='exec'
elif [ "$(git -C "$top" rev-parse --absolute-git-dir)" != "$(git -C "$top" rev-parse --path-format=absolute --git-common-dir)" ]; then
    case "$_docker_php_top" in
        "$_docker_php_main"/*)
            if _docker_php_same "$(_docker_php_mount "$_docker_php_main")" "$_docker_php_main"; then
                docker_php_mode=sub
                docker_php_workdir="/app${_docker_php_top#"$_docker_php_main"}"
            fi ;;
    esac
    [ "$docker_php_mode" != none ] || docker_php_mode=run
else
    docker_php_other=$_docker_php_src
fi

case "$docker_php_mode" in
    sub) docker_php_how="exec -w $docker_php_workdir" ;;
    run) docker_php_how="run --rm --no-deps" ;;
    *) docker_php_how="exec" ;;
esac

docker_php() {
    case "$docker_php_mode" in
        exec) docker compose --project-directory "$top" exec -T php "$@" ;;
        sub) docker compose --project-directory "$_docker_php_main" exec -T -w "$docker_php_workdir" php "$@" ;;
        run) docker compose --project-directory "$top" run --rm --no-deps -T --entrypoint docker-php-entrypoint php "$@" ;;
        *) return 1 ;;
    esac
}
