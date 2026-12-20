#!/bin/sh
# Tests of ux-review-gate.sh, on a small temporary repository: a changed component leads, step by
# step, to the pages that show it and to the PHP code that renders them (--pages); --files lists the
# UI files only; --mark, --check and --check-commit open once the review is recorded, and close
# again when a UI file changes. docker is replaced by a fake.
#
#   sh .claude/hooks/tests/ux-review-gate.test.sh
set -u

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

# --files: UI paths only, untracked included, git-ignored assets/vendor/ left out.
mkdir -p assets/vendor src/Repository
echo x > assets/vendor/lib.js
echo x > assets/app.js
echo '<?php' > src/Repository/X.php
out=$("$gate" --files "$repo")
if [ "$out" = assets/app.js ]; then echo "ok: --files lists the UI files only"; else fail "--files lists the UI files only" "$out"; fi

# --check, --mark, --check-commit, with a fake docker.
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
git add src/Repository/X.php
expect_status "commit without a UI file: --check-commit lets it through" 0 --check-commit
git add assets/app.js
expect_status "commit with a UI file, no review: --check-commit refuses" 2 --check-commit
PATH="$bin:$PATH" "$gate" --mark "$repo" >/dev/null
expect_status "review recorded: --check lets it through" 0 --check
expect_status "review recorded: --check-commit lets it through" 0 --check-commit
echo y >> assets/app.js
expect_status "UI file changed after the review: --check refuses again" 2 --check
printf '#!/bin/sh\nexit 1\n' > "$bin/docker"
PATH="$bin:$PATH" "$gate" --mark "$repo" >/dev/null
expect_status "no Docker: --check refuses even with a recorded review" 2 --check

[ "$failures" -eq 0 ] && echo "All cases pass." || { echo "$failures failing case(s)."; exit 1; }
