#!/bin/sh
# UX review gate: /ux-review only runs when the branch changes what users see, once per PR, when its CI
# is green; the merge waits until it has approved those changes.
#
#   ux-review-gate.sh --files [dir]         lists the UI files changed since the branch left
#                                           origin/main (committed or not, new ones included);
#   ux-review-gate.sh --pages [dir]         for each changed Twig template or component, the pages
#                                           that show it: the templates using it, step by step
#                                           (component, include, extends, embed, form theme), up to
#                                           the PHP code that renders them (controller, mailer);
#   ux-review-gate.sh --files --since <sha> [dir]
#   ux-review-gate.sh --pages --since <sha> [dir]
#                                           the same, only for what changed since <sha> (the commit an
#                                           earlier /ux-review report covered, an ancestor of HEAD): a
#                                           later pass reviews only that. A file the branch itself
#                                           doesn't change (brought by a merge of main) only counts on
#                                           the pages the branch also changes: --pages keeps those;
#   ux-review-gate.sh --last-report [dir]   the commit named by the latest `<!-- local-review:ux -->`
#                                           report on the open PR of the branch (or of the detached
#                                           HEAD's commit), if it is an ancestor of HEAD; empty otherwise;
#   ux-review-gate.sh --mark [dir]          records that /ux-review approved their current state;
#   ux-review-gate.sh --check [dir]         exit code 2 and what to do when UI files changed with no
#                                           approved review since;
#   ux-review-gate.sh --check-merge <sha> [dir]
#                                           the same before `gh pr merge` (called by guard-bash.sh), when
#                                           the PR changes the UI, from a checkout that must be on the PR's head commit <sha>: the
#                                           review is recorded in the PR's own worktree;
#   ux-review-gate.sh --stop                Claude Code Stop hook (JSON input on stdin): before the
#                                           session ends its turn, exit code 2 and a reminder when UI
#                                           files changed, the checks of the branch's open PR are all
#                                           green on HEAD and no review covers their current state,
#                                           neither a passed one recorded here (--mark) nor a report on
#                                           the branch's open PR (a `<!-- local-review:ux -->` comment
#                                           whose "Commit <sha>" has the same UI files). Once per
#                                           turn: a reminder, not a lock.
#
# The mark is a fingerprint of those files' content, kept in the checkout's git dir (one per
# worktree): a UI change after the review makes it stale. Without Docker to run the stack and the
# review, the gate refuses: a UI change isn't merged without a browser. Without origin/main (shallow
# clone, other remote), it sees no file and lets everything through; the PR's review takes over.
set -u

mode=${1:-}
dir=${2:-.}
since=''
if [ "${2:-}" = --since ]; then
    case "$mode" in
        --files|--pages) ;;
        *) echo "--since only goes with --files or --pages." >&2; exit 1 ;;
    esac
    since=${3:-}
    dir=${4:-.}
    [ -n "$since" ] || { echo "--since needs a commit." >&2; exit 1; }
fi
if [ "$mode" = --check-merge ]; then
    merge_sha=${2:-}
    dir=${3:-.}
fi
if [ "$mode" = --stop ]; then
    # The session's folder, else the repository's (a session that moved outside it).
    # Without jq, nothing can be read: no reminder (a Stop hook that can't tell would never let go).
    command -v jq >/dev/null || exit 0
    # Not in the CI: its Claude review keeps the repository's hooks and can't run /ux-review.
    [ -n "${GITHUB_ACTIONS:-}" ] && exit 0
    input=$(cat)
    [ "$(printf '%s' "$input" | jq -r '.stop_hook_active // false' 2>/dev/null)" = true ] && exit 0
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

# UI files that differ between <since> and the working tree (untracked ones included).
ui_files_since() {
    # shellcheck disable=SC2086
    { git -c core.quotepath=false diff --no-renames --name-only "$since" -- $UI_PATHS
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

# Pages of each changed template or component (the file list on standard input). A file with no page
# found says so: the review then picks its pages by hand.
pages() {
    while IFS= read -r f; do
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

# Pages of what changed since <since>. A file of the branch's own diff keeps all its pages; one the
# branch doesn't change (brought by a merge of main) keeps only the pages the branch's own files also
# lead to, where the two changes meet. The walk only follows templates and components: when the branch
# also changes another UI file (controller, form, CSS, translation...), whose pages it can't tell,
# main's files keep all their pages.
pages_since() {
    branch_files=$(mktemp) && branch_pages=$(mktemp) && out=$(mktemp) || return 1
    ui_files > "$branch_files"
    if grep -qvE '^(templates/.*\.twig|src/Twig/Components/.*\.php)$' "$branch_files"; then
        ui_files_since | pages
        rm -f "$branch_files" "$branch_pages" "$out"
        return
    fi
    pages < "$branch_files" | grep '^  - ' | sort -u > "$branch_pages"
    ui_files_since | pages > "$out"
    current=''
    kept=0
    end_group() {
        [ -z "$current" ] || grep -qxF "$current" "$branch_files" || [ "$kept" = 1 ] \
            || echo "  (not changed by the branch, and on none of its pages: nothing to review)"
    }
    while IFS= read -r line; do
        case "$line" in
            '  '*)
                if grep -qxF "$current" "$branch_files"; then
                    printf '%s\n' "$line"
                elif [ "$line" = '  (no page found: pick the pages by hand)' ]; then
                    printf '%s\n' "$line"
                    kept=1
                elif grep -qxF -- "$line" "$branch_pages"; then
                    printf '%s\n' "$line"
                    kept=1
                fi ;;
            *)
                end_group
                current=$line
                kept=0
                if grep -qxF "$current" "$branch_files"; then echo "$current"; else echo "$current (not changed by the branch: only the pages it also changes)"; fi ;;
        esac
    done < "$out"
    end_group
    rm -f "$branch_files" "$branch_pages" "$out"
}

mark_file="$(git rev-parse --absolute-git-dir)/ux-review-ok"

marked() { [ -f "$mark_file" ] && [ "$(cat "$mark_file")" = "$(fingerprint)" ]; }

refuse_unless_marked() {
    files=$(ui_files)
    [ -n "$files" ] || exit 0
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
# The commit named by the latest `<!-- local-review:ux -->` report on the open PR of the branch, or,
# on a detached HEAD (a review checkout), of the PR whose commits hold HEAD. Empty
# when there is none or it isn't here.
last_report_sha() {
    slug=$(git remote get-url origin 2>/dev/null | sed -E 's#^.*github\.com[:/]##; s#\.git$##')
    branch=$(git branch --show-current)
    [ -n "$slug" ] && command -v gh >/dev/null && command -v jq >/dev/null || return 0
    if [ -n "$branch" ]; then
        pr=$(gh api "repos/$slug/pulls?state=open&head=${slug%%/*}:$branch" --jq '.[0].number // empty' 2>/dev/null)
    else
        pr=$(gh api "repos/$slug/commits/$(git rev-parse HEAD)/pulls" --jq '[.[] | select(.state == "open")][0].number // empty' 2>/dev/null)
    fi
    [ -n "$pr" ] || return 0
    sha=$(gh api "repos/$slug/issues/$pr/comments" --paginate --slurp 2>/dev/null \
        | jq -r '[.[][] | .body // "" | select(startswith("<!-- local-review:ux -->"))] | last // ""' 2>/dev/null \
        | grep -oE 'Commit [0-9a-f]{40}' | tail -n 1 | cut -d' ' -f2)
    [ -n "$sha" ] && git cat-file -e "$sha^{commit}" 2>/dev/null && echo "$sha"
}

# The branch has an open PR whose checks, on HEAD, are all finished and green: the time for the UX
# review. Any read error counts as no.
pr_is_green() {
    command -v gh >/dev/null && command -v jq >/dev/null || return 1
    slug=$(git remote get-url origin 2>/dev/null | sed -E 's#^.*github\.com[:/]##; s#\.git$##')
    branch=$(git branch --show-current)
    head=$(gh api "repos/$slug/pulls?state=open&head=${slug%%/*}:$branch" --jq '.[0].head.sha // empty' 2>/dev/null)
    [ -n "$head" ] && [ "$head" = "$(git rev-parse HEAD)" ] || return 1
    gh api "repos/$slug/commits/$head/check-runs?per_page=100" 2>/dev/null | jq -e '
        [.check_runs[] | {name, ok: (.status == "completed" and (.conclusion | IN("success", "neutral", "skipped")))}]
        | all(.ok) and any(.name == "browser")' >/dev/null 2>&1
}

pr_report_covers() {
    [ -n "$(git branch --show-current)" ] || return 1
    sha=$(last_report_sha)
    [ -n "$sha" ] || return 1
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
        pr_is_green || exit 0
        pr_report_covers && exit 0
        count=$(printf '%s\n' "$files" | wc -l | tr -d ' ')
        {
            echo "Reminder: the PR's checks are green, the UI changed since origin/main ($count files) and no UX review covers its current"
            echo "state, neither a passed one recorded in this checkout nor a report on the branch's open PR"
            echo "(a <!-- local-review:ux --> report ending with \"Commit <sha>\" whose UI files match)."
            echo "Run /ux-review now and publish its report on the PR. After its fixes, one second pass checks"
            echo "them; an important finding still there goes to the user, not to a third pass. If you wait for"
            echo "the user, say so and end the turn: this reminder comes once per turn."
        } >&2
        exit 2
        ;;
    --files|--pages)
        if [ -z "$since" ]; then
            if [ "$mode" = --files ]; then ui_files; else ui_files | pages; fi
            exit 0
        fi
        # Without origin/main, the branch's own files can't be told from main's.
        if ! git merge-base origin/main HEAD >/dev/null 2>&1; then
            echo "No origin/main here (shallow clone, other remote, not fetched): fetch it, or review the whole branch, without --since." >&2
            exit 1
        fi
        if ! git cat-file -e "$since^{commit}" 2>/dev/null || ! git merge-base --is-ancestor "$since" HEAD; then
            echo "$since is not a commit of this branch's history (rebased, or not fetched): review the whole branch, without --since." >&2
            exit 1
        fi
        if [ "$mode" = --files ]; then ui_files_since; else pages_since; fi
        ;;
    --last-report)
        sha=$(last_report_sha)
        [ -z "$sha" ] || ! git merge-base --is-ancestor "$sha" HEAD || echo "$sha"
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
    --check-merge)
        # The PR's own files, read from its head commit: the current checkout may be on another branch.
        git cat-file -e "$merge_sha^{commit}" 2>/dev/null || git fetch -q origin "$merge_sha" 2>/dev/null
        if base=$(git merge-base origin/main "$merge_sha" 2>/dev/null); then
            # shellcheck disable=SC2086
            pr_ui=$(git diff --no-renames --name-only "$base" "$merge_sha" -- $UI_PATHS) && [ -z "$pr_ui" ] && exit 0
        fi
        if [ "$(git rev-parse HEAD)" != "$merge_sha" ]; then
            echo "Refused: the PR changes the UI and this checkout isn't on the PR's head commit ($merge_sha), so its UX review can't be checked. Run the merge from the PR's worktree, up to date with its branch." >&2
            exit 2
        fi
        refuse_unless_marked
        ;;
    --check-commit)
        # A commit no longer waits for the review. Still accepted: another checkout's older
        # pre-commit may call it from this worktree.
        exit 0
        ;;
    *)
        echo "Usage: $0 --files|--pages [--since <sha>] [dir], --last-report|--mark|--check [dir], --check-merge <sha> [dir], or --stop" >&2
        exit 1
        ;;
esac
