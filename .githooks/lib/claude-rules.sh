# shellcheck shell=sh
# Branch rules of CLAUDE.md ("Git") for a Claude Code session (CLAUDECODE=1), read in the real
# repository by pre-commit and pre-push, however the command is written. A commit made by hand is not
# concerned. To be sourced.
#
# A branch is <type>/<slug> (<type>/<issue>-<slug> when there is an issue), in a cloud session too:
# the claude/<slug> branch such a session is given is replaced by one in this format.

# claude_check_branch <branch> <commit|push>: exit code 1 and what to do when the branch doesn't fit.
claude_check_branch() {
    case "$1" in
        '') return 0 ;;
        main)
            echo "$2 refused: no $2 on main. Create a branch <type>/<issue>-<slug> (CLAUDE.md, \"Git\")." >&2
            return 1 ;;
    esac
    types='feat|fix|docs|refactor|test|chore|ci|perf|style'
    if ! printf '%s' "$1" | grep -qE "^($types)/[a-z0-9][a-z0-9._-]*\$"; then
        echo "$2 refused: the branch \"$1\" doesn't follow the format <type>/<issue>-<slug>." >&2
        if [ "${CLAUDE_CODE_REMOTE:-}" = true ]; then
            echo "Cloud session: create the branch, git switch -c <type>/<issue>-<slug> origin/main, and push that one (docs/dev-environment.md, \"Cloud session\")." >&2
        else
            echo "Rename it first: git branch -m <type>/<issue>-<slug> (e.g. feat/5-program-builder, fix/login-redirect)." >&2
        fi
        return 1
    fi
}
