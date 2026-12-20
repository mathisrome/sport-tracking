#!/bin/sh
# Rates a pull request according to the "Risk grid" of REVIEW.md, for claude-review.yaml.
#
#   risk.sh paths <changed files> <sensitive-paths.txt> <watched-paths.txt> <output folder>
#     Writes sensitive.txt (files always sensitive) and watched.txt (files to judge, outside the
#     former) into the folder, one path per line. The lists are the base branch's; a missing list of
#     watched paths (older base) gives none.
#
#   risk.sh level <review's opinion> <output folder> <important findings closed by a reply>
#     Prints the level kept: an always-sensitive path, or an important finding closed by a mere
#     reply, gives `sensitive`; a watched path raises `low` to `medium`; an unreadable opinion gives
#     `sensitive`.
set -u

paths() {
    changed=$1 sensitive_list=$2 watched_list=$3 out=$4
    patterns=$(mktemp) || exit 1
    trap 'rm -f "$patterns"' EXIT
    sed -e '/^#/d' -e '/^$/d' "$sensitive_list" > "$patterns" 2>/dev/null
    [ -s "$patterns" ] || { echo "Sensitive paths list empty or missing: $sensitive_list" >&2; exit 1; }
    mkdir -p "$out"
    grep -E -f "$patterns" "$changed" > "$out/sensitive.txt" || true
    : > "$out/watched.txt"
    [ -f "$watched_list" ] || return 0
    sed -e '/^#/d' -e '/^$/d' "$watched_list" > "$patterns"
    [ -s "$patterns" ] || { echo "Watched paths list empty: $watched_list" >&2; exit 1; }
    grep -E -f "$patterns" "$changed" | grep -v -x -F -f "$out/sensitive.txt" > "$out/watched.txt" || true
}

level() {
    risk=$1 out=$2 answered=$3
    case "$risk" in low|medium|sensitive) ;; *) risk=sensitive ;; esac
    case "$answered" in ''|*[!0-9]*) answered=1 ;; esac
    if [ -s "$out/sensitive.txt" ] || [ ! -f "$out/sensitive.txt" ] || [ "$answered" -gt 0 ]; then
        risk=sensitive
    elif [ -s "$out/watched.txt" ] && [ "$risk" = low ]; then
        risk=medium
    fi
    echo "$risk"
}

case "${1:-}" in
    paths) [ $# -eq 5 ] || { echo "usage: risk.sh paths <changed> <sensitive> <watched> <output>" >&2; exit 2; }; shift; paths "$@" ;;
    level) [ $# -eq 4 ] || { echo "usage: risk.sh level <opinion> <output> <answered>" >&2; exit 2; }; shift; level "$@" ;;
    *) echo "usage: risk.sh paths|level ..." >&2; exit 2 ;;
esac
