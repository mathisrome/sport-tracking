#!/bin/sh
# Tests of ux-review-gate.sh, on a small temporary repository: a changed component leads, step by
# step, to the pages that show it and to the PHP code that renders them (--pages); --files lists the
# UI files only; --mark and --check open once the review is recorded, and close
# again when a UI file changes; --stop reminds the session, once the PR's checks are green, until a
# review recorded here or a report on the PR covers the UI; --since narrows --files and --pages to what
# changed since a reviewed commit; --last-report finds that commit on the PR. docker and gh are
# replaced by fakes.
#
#   sh .claude/hooks/tests/ux-review-gate.test.sh
set -u
unset GITHUB_ACTIONS

here=$(cd "$(dirname "$0")" && pwd)
gate="$here/../ux-review-gate.sh"
repo=$(mktemp -d)
trap 'rm -rf "$repo"' EXIT

cd "$repo" || exit 1
git init -q
git config user.email test@example.com
git config user.name test
mkdir -p templates/components/List templates/page templates/other templates/form templates/email \
    src/Controller src/Service src/Twig/Components/List config/packages
printf '<div>{%% block content %%}{%% endblock %%}</div>\n' > templates/components/Panel.html.twig
printf '<p>empty</p>\n' > templates/components/List/Empty.html.twig
printf '<twig:Panel>{{ include(%s) }}</twig:Panel>\n' "'page/_summary.html.twig'" > templates/page/_card.html.twig
printf '<p>summary</p>\n' > templates/page/_summary.html.twig
printf '{%% extends %s %%}{%% block main %%}<twig:Panel />{%% endblock %%}\n' "'base.html.twig'" > templates/page/show.html.twig
printf '{{ include("page/_card.html.twig") }}<twig:PanelGroup />\n' > templates/other/index.html.twig
printf '<twig:Admin:ItemPicker />\n' > templates/other/picker.html.twig
printf '{{ form_start(form) }}{{ form_end(form) }}\n' > templates/other/edit.html.twig
printf '<ul></ul>\n' > templates/components/List/Picklist.html.twig
printf '<p>orphan</p>\n' > templates/components/Orphan.html.twig
printf '{%% block form_row %%}{%% endblock %%}\n' > templates/form/theme.html.twig
printf '<p>{{ coach }} invites you</p>\n' > templates/email/invitation.html.twig
printf "twig:\n    form_themes: ['form/theme.html.twig']\n" > config/packages/twig.yaml
cat > src/Controller/PageController.php <<'PHP'
<?php
final class PageController
{
    public function show(): Response
    {
        return $this->render('page/show.html.twig');
    }

    public function index(): Response
    {
        return $this->render("other/index.html.twig");
    }

    public function picker(): Response
    {
        return $this->render('other/picker.html.twig');
    }

    public function edit(): Response
    {
        return $this->render('other/edit.html.twig');
    }
}
PHP
cat > src/Service/Invitations.php <<'PHP'
<?php
final class Invitations
{
    public function send(): void
    {
        $email = (new TemplatedEmail())
            ->htmlTemplate('email/invitation.html.twig');
    }
}
PHP
# A component whose name differs from the path of its shared template, and the base class it extends.
cat > src/Twig/Components/List/AbstractPicklist.php <<'PHP'
<?php
abstract class AbstractPicklist {}
PHP
cat > src/Twig/Components/List/ItemPicker.php <<'PHP'
<?php
#[AsLiveComponent(
    name: 'Admin:ItemPicker',
    template: 'components/List/Picklist.html.twig',
)]
final class ItemPicker extends AbstractPicklist {}
PHP
# A `final readonly` component, called by the layout.
cat > src/Twig/Components/Flash.php <<'PHP'
<?php
#[AsTwigComponent]
final readonly class Flash {}
PHP
printf '<twig:Flash />{%% block main %%}{%% endblock %%}\n' > templates/base.html.twig
printf 'assets/vendor/\n' > .gitignore
git add -A && git commit -q -m init
git update-ref refs/remotes/origin/main HEAD

failures=0
fail() { # fail <description> <output>
    echo "FAIL: $1"
    printf '%s\n' "$2" | sed 's/^/    /'
    failures=$((failures + 1))
}
# expect <description> <expected pattern (whole line)> | <absent pattern, prefixed with !>
expect() {
    name=$1
    shift
    out=$("$gate" --pages "$repo")
    for want in "$@"; do
        case "$want" in
            !*) ! printf '%s\n' "$out" | grep -qF -- "${want#!}" && continue ;;
            *) printf '%s\n' "$out" | grep -qxF -- "$want" && continue ;;
        esac
        fail "$name: \"$want\"" "$out"
        return
    done
    echo "ok: $name"
}

echo '<!-- changed -->' >> templates/components/Panel.html.twig
expect "a component leads to the pages using it, directly or through a partial" \
    'templates/components/Panel.html.twig' \
    '  - templates/page/show.html.twig: PageController::show (src/Controller/PageController.php:6)' \
    '  - templates/other/index.html.twig: PageController::index (src/Controller/PageController.php:11)' \
    '!PanelGroup'
git checkout -q -- .

echo '<!-- changed -->' >> templates/page/_summary.html.twig
expect "a partial leads to the pages through include, going up through components" \
    'templates/page/_summary.html.twig' \
    '  - templates/other/index.html.twig: PageController::index (src/Controller/PageController.php:11)' \
    '!page/show.html.twig'
git checkout -q -- .

echo '<!-- changed -->' >> templates/base.html.twig
expect "a layout leads to the pages extending it" \
    '  - templates/page/show.html.twig: PageController::show (src/Controller/PageController.php:6)'
git checkout -q -- .

echo '// changed' >> src/Twig/Components/List/ItemPicker.php
expect "a PHP component counts by its attribute's name (on several lines)" \
    'src/Twig/Components/List/ItemPicker.php' \
    '  - templates/other/picker.html.twig: PageController::picker (src/Controller/PageController.php:16)'
git checkout -q -- .

echo '<!-- changed -->' >> templates/components/List/Picklist.html.twig
expect "a shared template leads to the components declaring it" \
    '  - templates/other/picker.html.twig: PageController::picker (src/Controller/PageController.php:16)'
git checkout -q -- .

echo '// changed' >> src/Twig/Components/List/AbstractPicklist.php
expect "a base class leads to its subclasses' pages" \
    'src/Twig/Components/List/AbstractPicklist.php' \
    '  - templates/other/picker.html.twig: PageController::picker (src/Controller/PageController.php:16)'
git checkout -q -- .

echo '// changed' >> src/Twig/Components/Flash.php
expect "a final readonly component leads to its layout's pages" \
    'src/Twig/Components/Flash.php' \
    '  - templates/page/show.html.twig: PageController::show (src/Controller/PageController.php:6)'
git checkout -q -- .

echo '{# changed #}' >> templates/form/theme.html.twig
expect "the form theme leads to the pages rendering a form" \
    'templates/form/theme.html.twig' \
    '  - templates/other/edit.html.twig: PageController::edit (src/Controller/PageController.php:21)' \
    '!other/index.html.twig'
git checkout -q -- .

echo '<!-- changed -->' >> templates/email/invitation.html.twig
expect "an email template leads to the service sending it" \
    '  - templates/email/invitation.html.twig: Invitations::send (src/Service/Invitations.php:7)'
git checkout -q -- .

echo '<!-- changed -->' >> templates/components/Orphan.html.twig
expect "a file with no page says so" \
    'templates/components/Orphan.html.twig' \
    '  (no page found: pick the pages by hand)'
git checkout -q -- .

expect "nothing changed, nothing to list" '!templates'

# --since <sha>: a later pass only sees what changed since the reviewed commit; a file brought by a
# merge of main only keeps the pages the branch also changes.
expect_since() { # expect_since <description> <mode> <expected pattern (whole line)> | <!absent>
    name=$1 mode=$2
    shift 2
    out=$("$gate" "$mode" --since "$reviewed" "$repo")
    for want in "$@"; do
        case "$want" in
            !*) ! printf '%s\n' "$out" | grep -qF -- "${want#!}" && continue ;;
            *) printf '%s\n' "$out" | grep -qxF -- "$want" && continue ;;
        esac
        fail "$name: \"$want\"" "$out"
        return
    done
    echo "ok: $name"
}
start=$(git branch --show-current)
git checkout -q -b since-test
echo '<!-- changed -->' >> templates/components/Panel.html.twig
git commit -qam "feat(x): panel"
reviewed=$(git rev-parse HEAD)
expect_since "--since: nothing changed since the review, nothing to list" --pages '!templates'
echo '<!-- fixed -->' >> templates/page/_summary.html.twig
expect_since "--since: --files lists only what changed since the review" --files \
    'templates/page/_summary.html.twig' '!Panel'
expect_since "--since: --pages leads only to the pages of what changed since" --pages \
    'templates/page/_summary.html.twig' \
    '  - templates/other/index.html.twig: PageController::index (src/Controller/PageController.php:11)' \
    '!page/show.html.twig'
git commit -qam "fix(x): summary"
git checkout -q "$start"
echo '<!-- main -->' >> templates/base.html.twig
echo '<!-- main -->' >> templates/email/invitation.html.twig
git commit -qam "feat(y): main"
git update-ref refs/remotes/origin/main HEAD
git checkout -q since-test
git merge -q --no-edit "$start"
expect_since "--since: a file from main keeps only the pages the branch also changes" --pages \
    'templates/base.html.twig (not changed by the branch: only the pages it also changes)' \
    '  - templates/page/show.html.twig: PageController::show (src/Controller/PageController.php:6)' \
    'templates/email/invitation.html.twig (not changed by the branch: only the pages it also changes)' \
    '  (not changed by the branch, and on none of its pages: nothing to review)' \
    '!Invitations::send'
echo '// changed' >> src/Controller/PageController.php
expect_since "--since: the branch also changes a controller: main's files keep all their pages" --pages \
    '  - templates/email/invitation.html.twig: Invitations::send (src/Service/Invitations.php:7)' \
    '!nothing to review'
git checkout -q -- .
git checkout -q "$start"
git commit -q --allow-empty -m "chore: elsewhere"
reviewed=$(git rev-parse HEAD)
git checkout -q since-test
if "$gate" --pages --since "$reviewed" "$repo" >/dev/null 2>&1; then
    fail "--since: a commit outside the branch's history is refused" ""
else
    echo "ok: --since: a commit outside the branch's history is refused"
fi
if "$gate" --mark --since "$reviewed" "$repo" >/dev/null 2>&1; then
    fail "--since: only with --files or --pages" ""
else
    echo "ok: --since: only with --files or --pages"
fi
git update-ref -d refs/remotes/origin/main
if "$gate" --pages --since "$(git rev-parse HEAD~1)" "$repo" >/dev/null 2>&1; then
    fail "--since: refused without origin/main" ""
else
    echo "ok: --since: refused without origin/main"
fi
git checkout -q "$start"
git reset -q --hard HEAD~2
git branch -q -D since-test
git update-ref refs/remotes/origin/main HEAD

# --files: UI paths only, untracked included, git-ignored assets/vendor/ left out.
mkdir -p assets/vendor src/Repository
echo x > assets/vendor/lib.js
echo x > assets/app.js
echo '<?php' > src/Repository/X.php
out=$("$gate" --files "$repo")
if [ "$out" = assets/app.js ]; then echo "ok: --files lists the UI files only"; else fail "--files lists the UI files only" "$out"; fi

# --check, --mark, with a fake docker.
bin=$(mktemp -d)
trap 'rm -rf "$repo" "$bin"' EXIT
printf '#!/bin/sh\nexit 0\n' > "$bin/docker"
chmod +x "$bin/docker"
gate_status() { PATH="$bin:$PATH" "$gate" "$@" "$repo" >/dev/null 2>&1; echo $?; }
expect_status() { # expect_status <description> <expected code> <gate arguments…>
    name=$1 want=$2
    shift 2
    got=$(gate_status "$@")
    if [ "$got" = "$want" ]; then echo "ok: $name"; else fail "$name (code $got, expected $want)" ""; fi
}
expect_status "UI changed, no review: --check refuses" 2 --check
expect_status "an older pre-commit asks --check-commit: a commit no longer waits" 0 --check-commit
git add src/Repository/X.php assets/app.js
PATH="$bin:$PATH" "$gate" --mark "$repo" >/dev/null
expect_status "review recorded: --check lets it through" 0 --check
expect_status "review recorded, PR's head commit: --check-merge lets it through" 0 --check-merge "$(git rev-parse HEAD)"
expect_status "unknown commit: --check-merge refuses" 2 --check-merge 1111111111111111111111111111111111111111
# Another PR's head commit, made without leaving this checkout: with no UI file, then with one.
other_pr() { # other_pr <file>: a commit on main that adds this file
    blob=$(echo other | git hash-object -w --stdin)
    tree=$(export GIT_INDEX_FILE="$bin/index"; git read-tree origin/main; git update-index --add --cacheinfo "100644,$blob,$1"; git write-tree)
    git commit-tree "$tree" -p origin/main -m other
}
expect_status "another PR with no UI change: --check-merge lets it through" 0 --check-merge "$(other_pr README.md)"
expect_status "another PR that changes the UI: --check-merge refuses from here" 2 --check-merge "$(other_pr templates/other.html.twig)"
echo y >> assets/app.js
expect_status "UI file changed after the review: --check refuses again" 2 --check
git add -A && git commit -q -m "feat(x): ui"
expect_status "UI file changed after the review: --check-merge refuses" 2 --check-merge "$(git rev-parse HEAD)"
git reset -q --soft HEAD~1
printf '#!/bin/sh\nexit 1\n' > "$bin/docker"
PATH="$bin:$PATH" "$gate" --mark "$repo" >/dev/null
expect_status "no Docker: --check refuses even with a recorded review" 2 --check

# --stop: the Stop hook. gh is a fake: the open PR is #7, its comments are in $bin/comments.json.
git remote add origin https://github.com/acme/app.git
git checkout -q -b feat/1-x
cat > "$bin/gh" <<'SH'
#!/bin/sh
case "$*" in
    *pulls\?*head.sha*) [ -f "$GH_FAKE_DIR/no-pr" ] || { [ -f "$GH_FAKE_DIR/old-head" ] && echo 0000 || git rev-parse HEAD; } ;;
    *check-runs*) cat "$GH_FAKE_DIR/checks.json" ;;
    *pulls\?*|*commits/*/pulls*) [ -f "$GH_FAKE_DIR/no-pr" ] || echo 7 ;;
    *issues/7/comments*) cat "$GH_FAKE_DIR/comments.json" ;;
    *) exit 1 ;;
esac
SH
chmod +x "$bin/gh"
echo '[[]]' > "$bin/comments.json"
green='{"check_runs":[{"name":"browser","status":"completed","conclusion":"success"},{"name":"reuse","status":"completed","conclusion":"skipped"}]}'
echo "$green" > "$bin/checks.json"
stop_status() { # stop_status <stop_hook_active> [cwd]
    printf '{"stop_hook_active":%s,"cwd":"%s"}' "$1" "${2:-$repo}" \
        | GH_FAKE_DIR=$bin CLAUDE_PROJECT_DIR=$repo PATH="$bin:$PATH" "$gate" --stop >/dev/null 2>&1
    echo $?
}
expect_stop() { # expect_stop <description> <expected code> <stop_hook_active> [cwd]
    name=$1 want=$2
    shift 2
    got=$(stop_status "$@")
    if [ "$got" = "$want" ]; then echo "ok: $name"; else fail "$name (code $got, expected $want)" ""; fi
}
git stash -q -u
expect_stop "--stop: no UI change: passes" 0 false
git stash pop -q
echo z >> assets/app.js
expect_stop "--stop: UI changed, no review, no report: reminds" 2 false
echo '{"check_runs":[{"name":"browser","status":"in_progress","conclusion":null}]}' > "$bin/checks.json"
expect_stop "--stop: the PR's checks still run: no reminder yet" 0 false
echo '{"check_runs":[{"name":"browser","status":"completed","conclusion":"failure"}]}' > "$bin/checks.json"
expect_stop "--stop: a check failed: no reminder yet" 0 false
echo '{"check_runs":[{"name":"hooks","status":"completed","conclusion":"success"}]}' > "$bin/checks.json"
expect_stop "--stop: the browser check hasn't appeared: no reminder yet" 0 false
echo "$green" > "$bin/checks.json"
touch "$bin/old-head"
expect_stop "--stop: HEAD not pushed yet: no reminder yet" 0 false
rm "$bin/old-head"
expect_stop "--stop: once per turn (stop_hook_active)" 0 true
expect_stop "--stop: session outside the repository, CLAUDE_PROJECT_DIR used" 2 false /
got=$(printf '{"stop_hook_active":false,"cwd":"%s"}' "$repo" | GITHUB_ACTIONS=true PATH="$bin:$PATH" "$gate" --stop >/dev/null 2>&1; echo $?)
if [ "$got" = 0 ]; then echo "ok: --stop: in the CI (GITHUB_ACTIONS): no reminder"; else fail "--stop in the CI (code $got)" ""; fi
git stash -q
git checkout -q --detach
git stash pop -q
expect_stop "--stop: detached HEAD: no reminder" 0 false
git stash -q
git checkout -q feat/1-x
git stash pop -q
git add -A && git commit -q -m "feat(x): ui"
reviewed=$(git rev-parse HEAD)
printf '[[{"body":"<!-- local-review:ux -->\\nNo UX issues found\\n\\nCommit %s"}]]' "$reviewed" > "$bin/comments.json"
expect_stop "--stop: PR report on the current UI: passes" 0 false
out=$(GH_FAKE_DIR=$bin PATH="$bin:$PATH" "$gate" --last-report "$repo")
if [ "$out" = "$reviewed" ]; then echo "ok: --last-report gives the commit of the PR's latest UX report"; else fail "--last-report" "$out"; fi
git checkout -q --detach
out=$(GH_FAKE_DIR=$bin PATH="$bin:$PATH" "$gate" --last-report "$repo")
if [ "$out" = "$reviewed" ]; then echo "ok: --last-report on a detached HEAD (review checkout)"; else fail "--last-report detached" "$out"; fi
git checkout -q feat/1-x
echo '<?php' > src/Repository/Y.php
git add -A && git commit -q -m "feat(x): no ui"
expect_stop "--stop: non-UI commit after the report: still passes" 0 false
echo w >> assets/app.js
expect_stop "--stop: UI changed after the report (uncommitted): reminds" 2 false
git commit -qam "feat(x): more ui"
expect_stop "--stop: UI committed after the report: reminds" 2 false
echo x > assets/new.js
git checkout -q "$reviewed" -- assets/app.js
expect_stop "--stop: untracked UI file after the report: reminds" 2 false
rm assets/new.js
printf '[[{"body":"quote <!-- local-review:ux --> Commit %s"}]]' "$reviewed" > "$bin/comments.json"
expect_stop "--stop: a comment quoting the marker isn't a report" 2 false
touch "$bin/no-pr"
expect_stop "--stop: no open PR: no reminder yet" 0 false
rm "$bin/no-pr"
PATH="$bin:$PATH" "$gate" --mark "$repo" >/dev/null
expect_stop "--stop: review recorded in this checkout: passes" 0 false

[ "$failures" -eq 0 ] && echo "All cases pass." || { echo "$failures failing case(s)."; exit 1; }
