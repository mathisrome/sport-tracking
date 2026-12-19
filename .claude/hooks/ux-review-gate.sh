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
#                                           reads the index of the commit in progress).
#
# The mark is a fingerprint of those files' content, kept in the checkout's git dir (one per
# worktree): a UI change after the review makes it stale. Without Docker to run the stack and the
# review, the gate refuses: a UI change doesn't leave without a browser. Without origin/main (shallow
# clone, other remote), it sees no file and lets everything through; the PR's review takes over.
set -u

mode=${1:-}
dir=${2:-.}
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
    [ -f "$mark_file" ] && [ "$(cat "$mark_file")" = "$(fingerprint)" ] && exit 0
    count=$(printf '%s\n' "$files" | wc -l | tr -d ' ')
    {
        echo "Refused: the UI changed since origin/main with no approved UX review ($count files):"
        printf '%s\n' "$files" | head -n 15 | sed 's/^/- /'
        [ "$count" -le 15 ] || echo "- and $((count - 15)) more"
        echo "Run /ux-review; once its important findings are fixed, it records the review (--mark)."
    } >&2
    exit 2
}

case "$mode" in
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
        echo "Usage: $0 --files|--pages|--mark|--check|--check-commit [dir]" >&2
        exit 1
        ;;
esac
