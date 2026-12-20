#!/bin/sh
# UX review gate: /ux-review only runs when the branch changes what users see, and a commit or a PR
# waits until it has approved those changes.
#
#   ux-review-gate.sh --files [dir]         lists the UI files changed since the branch left
#                                           origin/main (committed or not, new ones included);
#   ux-review-gate.sh --pages [dir]         for each changed Twig template or component, the pages
#                                           that show it: the templates using it, step by step
#                                           (component, include, extends, embed, form theme), up to
#                                           the PHP code that renders them (controller, mailer);
#   ux-review-gate.sh --mark [dir]          records that /ux-review approved their current state;
#   ux-review-gate.sh --check [dir]         exit code 2 and what to do when UI files changed with no
#                                           approved review since (called by guard-bash.sh before
#                                           `gh pr create`);
#   ux-review-gate.sh --check-commit [dir]  the same, only when the commit stages a UI file (called
#                                           by .githooks/pre-commit in a Claude Code session, which
#                                           reads the index of the commit in progress);
#   ux-review-gate.sh --stop                Claude Code Stop hook (JSON input on stdin): before the
#                                           session ends its turn, exit code 2 and a reminder when UI
#                                           files changed and no review covers their current state,
#                                           neither a passed one recorded here (--mark) nor a report on
#                                           the branch's open PR (a `<!-- local-review:ux -->` comment
#                                           whose "Commit <sha>" has the same UI files). Once per
#                                           turn: a reminder, not a lock.
#
# In a cloud session (CLAUDE_CODE_REMOTE=true), --check and --check-commit only warn: the session
# commits and pushes its UI changes before /ux-review, which may run on the user's Mac, in another
# checkout whose mark this one can't see (CLAUDE.md, "UX review on the Mac"). There, --stop reminds
# the session, and merge-gate.sh still refuses the merge without a published report covering the
# head commit's UI files.
#
# The mark is a fingerprint of those files' content, kept in the checkout's git dir (one per
# worktree): a UI change after the review makes it stale. Without Docker to run the stack and the
# review, the gate refuses: a UI change doesn't leave without a browser. Without origin/main (shallow
# clone, other remote), it sees no file and lets everything through; the PR's review takes over.
set -u

mode=${1:-}
dir=${2:-.}
if [ "$mode" = --stop ]; then
    # The session's folder, else the repository's (a cloud session starts in the folder of the clones).
    # Without jq, nothing can be read: no reminder (a Stop hook that can't tell would never let go).
    command -v jq >/dev/null || exit 0
    # Not in the CI: its Claude review keeps the repository's hooks and can't run /ux-review.
    [ -n "${GITHUB_ACTIONS:-}" ] && exit 0
    input=$(cat)
    [ "$(printf '%s' "$input" | jq -r '.stop_hook_active // false' 2>/dev/null)" = true ] && exit 0
    # In a cloud session, .claude/cloud/user-hook.sh gives the repository as cwd and CLAUDE_PROJECT_DIR.
    dir=$(printf '%s' "$input" | jq -r '.cwd // empty' 2>/dev/null)
    git -C "${dir:-.}" rev-parse --show-toplevel >/dev/null 2>&1 || dir=${CLAUDE_PROJECT_DIR:-.}
fi
top=$(git -C "$dir" rev-parse --show-toplevel 2>/dev/null) || exit 0
cd "$top" || exit 0

# What users see: templates, assets, Twig components, controllers, forms, labels (translatable
# enums, translations). .claude/hooks/merge-gate.sh uses the same list: change both together.
# assets/vendor/ (importmap:install) is git-ignored, so neither git command below lists it.
UI_PATHS='templates/ assets/ src/Twig/ src/Controller/ src/Form/ src/Enum/ translations/'

# Plain names (quotepath) and no rename detection: the list is the same before and after the commit.
ui_files() {
    base=$(git merge-base origin/main HEAD 2>/dev/null) || return 0
    # shellcheck disable=SC2086
    { git -c core.quotepath=false diff --no-renames --name-only "$base" -- $UI_PATHS
      git -c core.quotepath=false ls-files --others --exclude-standard -- $UI_PATHS; } | sort -u
}

fingerprint() {
    ui_files | while IFS= read -r f; do
        if [ -f "$f" ]; then printf '%s %s\n' "$f" "$(git hash-object -- "$f")"; else printf '%s deleted\n' "$f"; fi
    done | git hash-object --stdin
}

# The walk goes through nodes: "t <path under templates/>" or "n <component name>".

# A PHP component's name: the `name:` of its attribute, else its path under src/Twig/Components/
# ("Folder:Class", as `twig_component.defaults` in config/packages/twig_component.yaml).
component_name() {
    name=$(tr '\n' ' ' < "$1" | grep -oE "#\[As(Twig|Live)Component\([^]]*name: *'[^']+'" | head -n 1 | sed "s/.*name: *'\([^']*\)'.*/\1/")
    [ -n "$name" ] || name=$(printf '%s' "${1#src/Twig/Components/}" | sed -e 's/\.php$//' -e 's|/|:|g')
    printf '%s\n' "$name"
}

# The form themes of config/packages/twig.yaml (`form_themes: ['form/x.html.twig']`).
form_themes() {
    [ -f config/packages/twig.yaml ] || return 0
    sed -n 's/^ *form_themes: *\[\(.*\)\].*/\1/p' config/packages/twig.yaml | tr ',' '\n' | tr -d " '\""
}

# Start nodes of a changed file. A PHP component counts by its name, and a class others extend (an
# abstract list component) by each of its subclasses.
start_nodes() {
    case "$1" in
        templates/*.twig) printf 't %s\n' "${1#templates/}" ;;
        src/Twig/Components/*.php)
            class=$(basename "$1" .php)
            if grep -qE "^((final|abstract|readonly) )*class $class\b" "$1" && grep -qE '#\[As(Twig|Live)Component' "$1"; then
                printf 'n %s\n' "$(component_name "$1")"
            fi
            grep -rlE "^((final|abstract|readonly) )*class [A-Za-z0-9_]+ extends $class\b" src/Twig/Components | while IFS= read -r sub; do
                start_nodes "$sub"
            done ;;
    esac
}

# Nodes that use this node. A component: the templates calling it (<twig:Name…>, component('Name')).
# A template under components/: the components it renders, by the name taken from its path and by
# the classes declaring it (`template:`). A form theme: every template rendering a form. Another
# template: those including, extending or embedding it by its path.
users_of() {
    case "$1" in
        n\ *)
            name=${1#n }
            grep -rlE "<twig:$name([[:space:]/>]|$)|component\(['\"]${name}['\"]" templates | sed 's|^templates/|t |' ;;
        t\ components/*)
            tpl=${1#t }
            printf 'n %s\n' "$(printf '%s' "${tpl#components/}" | sed -e 's/\.html\.twig$//' -e 's|/|:|g')"
            grep -rlF "template: '$tpl'" src/Twig/Components | while IFS= read -r php; do
                printf 'n %s\n' "$(component_name "$php")"
            done ;;
        t\ *)
            tpl=${1#t }
            if form_themes | grep -qxF "$tpl"; then
                grep -rlE '\b(form|form_start|form_row|form_widget)\(' templates | sed 's|^templates/|t |' | grep -vxF "$1"
            fi
            grep -rlF -e "'$tpl'" -e "\"$tpl\"" templates | sed 's|^templates/|t |' | grep -vxF "$1" ;;
    esac
}

# PHP code that renders the template (a controller's render(), a mailer's htmlTemplate()...):
# "Class::method (file:line)". Components are left out: users_of already follows their `template:`.
renderers_of() {
    grep -rnF --include='*.php' -e "'$1'" -e "\"$1\"" src | grep -v '^src/Twig/Components/' | while IFS=: read -r file line _; do
        method=$(head -n "$line" "$file" | grep -oE 'function [A-Za-z0-9_]+' | tail -n 1 | cut -d' ' -f2)
        [ -n "$method" ] || continue
        printf '%s::%s (%s:%s)\n' "$(basename "$file" .php)" "$method" "$file" "$line"
    done
}

# Pages of each changed template or component. A file with no page found says so: the review then
# picks its pages by hand.
pages() {
    ui_files | while IFS= read -r f; do
        case "$f" in
            templates/*.twig|src/Twig/Components/*.php) ;;
            *) continue ;;
        esac
        seen=$(mktemp) && todo=$(mktemp) && found=$(mktemp) || return 1
        start_nodes "$f" > "$todo"
        while [ -s "$todo" ]; do
            node=$(head -n 1 "$todo")
            sed -i.bak 1d "$todo" && rm -f "$todo.bak"
            grep -qxF "$node" "$seen" && continue
            printf '%s\n' "$node" >> "$seen"
            case "$node" in
                t\ *) renderers_of "${node#t }" | sed "s|^|  - templates/${node#t }: |" >> "$found" ;;
            esac
            users_of "$node" >> "$todo"
        done
        echo "$f"
        if [ -s "$found" ]; then sort -u "$found"; else echo "  (no page found: pick the pages by hand)"; fi
        rm -f "$seen" "$todo" "$found"
    done
}

mark_file="$(git rev-parse --absolute-git-dir)/ux-review-ok"

marked() { [ -f "$mark_file" ] && [ "$(cat "$mark_file")" = "$(fingerprint)" ]; }

refuse_unless_marked() {
    files=$(ui_files)
    [ -n "$files" ] || exit 0
    if [ "${CLAUDE_CODE_REMOTE:-}" = true ]; then
        marked && exit 0
        {
            echo "Note: the UI changed with no UX review recorded in this checkout. Cloud session: let through,"
            echo "since /ux-review may run on the Mac (CLAUDE.md). Run it before saying the task is done."
        } >&2
        exit 0
    fi
    if ! docker info >/dev/null 2>&1; then
        {
            echo "Refused: the UI changed, and without Docker the UX review can't run (stack, browser)."
            echo "Start Docker and the stack (docs/dev-environment.md), then run /ux-review. A session without Docker leaves this change to a human."
        } >&2
        exit 2
    fi
    marked && exit 0
    count=$(printf '%s\n' "$files" | wc -l | tr -d ' ')
    {
        echo "Refused: the UI changed since origin/main with no approved UX review ($count files):"
        printf '%s\n' "$files" | head -n 15 | sed 's/^/- /'
        [ "$count" -le 15 ] || echo "- and $((count - 15)) more"
        echo "Run /ux-review; once its important findings are fixed, it records the review (--mark)."
    } >&2
    exit 2
}

# The latest `<!-- local-review:ux -->` report on the branch's open PR covers the current state: the
# commit it names exists here and the UI files are the same in it as in the working tree (none
# untracked). Any read error (no gh, no network, no PR) counts as no report.
pr_report_covers() {
    slug=$(git remote get-url origin 2>/dev/null | sed -E 's#^.*github\.com[:/]##; s#\.git$##')
    branch=$(git branch --show-current)
    [ -n "$slug" ] && [ -n "$branch" ] && command -v gh >/dev/null && command -v jq >/dev/null || return 1
    pr=$(gh api "repos/$slug/pulls?state=open&head=${slug%%/*}:$branch" --jq '.[0].number // empty' 2>/dev/null)
    [ -n "$pr" ] || return 1
    sha=$(gh api "repos/$slug/issues/$pr/comments" --paginate --slurp 2>/dev/null \
        | jq -r '[.[][] | .body // "" | select(startswith("<!-- local-review:ux -->"))] | last // ""' 2>/dev/null \
        | grep -oE 'Commit [0-9a-f]{40}' | tail -n 1 | cut -d' ' -f2)
    [ -n "$sha" ] && git cat-file -e "$sha^{commit}" 2>/dev/null || return 1
    # shellcheck disable=SC2086
    git diff --quiet "$sha" -- $UI_PATHS || return 1
    # shellcheck disable=SC2086
    [ -z "$(git ls-files --others --exclude-standard -- $UI_PATHS)" ]
}

case "$mode" in
    --stop)
        # A detached HEAD (a review checkout, a bisect) delivers nothing: no reminder.
        [ -n "$(git branch --show-current)" ] || exit 0
        files=$(ui_files)
        [ -n "$files" ] || exit 0
        marked && exit 0
        pr_report_covers && exit 0
        count=$(printf '%s\n' "$files" | wc -l | tr -d ' ')
        {
            echo "Reminder: the UI changed since origin/main ($count files) and no UX review covers its current"
            echo "state, neither a passed one recorded in this checkout nor a report on the branch's open PR"
            echo "(a <!-- local-review:ux --> report ending with \"Commit <sha>\" whose UI files match)."
            echo "Before saying the task is done: run /ux-review (on the Mac if it answers, else here; CLAUDE.md),"
            echo "fix its important findings, publish its report on the PR. If you aren't done yet (a review,"
            echo "the CI or the user to wait for), or this session only runs the review and hands its report"
            echo "back, say so and end the turn: this reminder comes once per turn."
        } >&2
        exit 2
        ;;
    --files)
        ui_files
        ;;
    --pages)
        pages
        ;;
    --mark)
        if [ -z "$(ui_files)" ]; then
            echo "No UI file changed: nothing to record."
        else
            fingerprint > "$mark_file"
            echo "UX review recorded for the current state of the UI files."
        fi
        ;;
    --check)
        refuse_unless_marked
        ;;
    --check-commit)
        # shellcheck disable=SC2086
        [ -n "$(git diff --cached --name-only -- $UI_PATHS)" ] || exit 0
        refuse_unless_marked
        ;;
    *)
        echo "Usage: $0 --files|--pages|--mark|--check|--check-commit [dir], or --stop" >&2
        exit 1
        ;;
esac
