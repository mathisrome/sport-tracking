#!/bin/sh
# Claude Code's merge gate, called by guard-bash.sh before `gh pr merge` or its REST equivalent
# (`gh api -X PUT repos/<repo>/pulls/<n>/merge`, translated by guard-bash.sh): the repository has no
# branch protection, so this gate applies the merge rule of CLAUDE.md ("Before saying it's done") and
# docs/pr-workflow.md. It reads GitHub, never the conversation, and only through the REST API
# (`gh api`, `gh run`): a Claude Code cloud session has no GraphQL.
#
#   merge-gate.sh <folder> <gh pr merge arguments...>
#
# Exit code 0: the merge may go. Exit code 2: refused, with the reason on standard error. Any read error
# (network, gh missing, unexpected answer) refuses: the gate closes when it can't judge.
#
# Two kinds of refusal: refuse() when Claude can fix it (correct the command or the branch, publish a
# report, wait for a CI run or a review in progress), with what to do; hand_over() when the PR is a
# human's (sensitive or missing label, sensitive path, a base other than main), the only case where
# the message says so.
#
# The merge goes only if, on the PR's head commit:
# - the command is `gh pr merge <n> --squash --match-head-commit <sha>`, without --admin or --auto (or
#   the matching REST call, see guard-bash.sh);
# - the PR is open, targets main, and <sha> is its head commit;
# - every check is finished and green (not in progress, failed or cancelled), `checks`, `tests` and
#   `review` included;
# - the Claude review summary ("## Claude review") is the one for this commit;
# - the PR carries exactly one risk label, `risk:low` or `risk:medium`;
# - no file of the PR (old path included) touches a sensitive path, list read on main;
# - the branch contains main (no commit of main missing) and the latest CI run on main is green;
# - the local review reports are published as PR comments: code and security always, UX when the
#   display changes (see CLAUDE.md); the latest UX report names its commit ("Commit <sha>"), an
#   ancestor of the head commit, and no display file of the PR has changed since (a merge of main
#   that changes one of these files counts too: new UX review).
set -u

dir=${1:-.}
shift || true
cd "$dir" 2>/dev/null || { echo "Merge refused: folder $dir not found." >&2; exit 2; }

# refuse <reason and what to do> [lines...]: to fix or to wait for, then run the merge again.
refuse() {
    {
        echo "Merge refused: $1"
        shift
        for line in "$@"; do echo "$line"; done
        echo "Rule: CLAUDE.md (\"Before saying it's done\") and docs/pr-workflow.md. Do what is said, then run the merge again with the head commit's sha."
    } >&2
    exit 2
}

# hand_over <reason> [lines...]: Claude doesn't merge this PR.
hand_over() {
    {
        echo "Merge refused: $1"
        shift
        for line in "$@"; do echo "$line"; done
        echo "This PR is a human's to merge (CLAUDE.md, \"Before saying it's done\", and docs/pr-workflow.md): don't merge it, tell the user and leave the PR open."
    } >&2
    exit 2
}

# unreadable <what couldn't be read>: the gate closes; a transient error is retried.
unreadable() {
    refuse "cannot read $1." "Try again in a moment (network, gh permissions); if the error persists, leave the merge to the user."
}

# Display files: the same as the UX review gate (ux-review-gate.sh).
UI_PATTERN='^(templates/|assets/|src/Twig/|src/Controller/|src/Form/|src/Enum/|translations/)'

pr=''
sha=''
squash=0
repo_arg=''
while [ $# -gt 0 ]; do
    case "$1" in
        --match-head-commit) [ $# -ge 2 ] || refuse "--match-head-commit without a commit."; sha=$2; shift ;;
        --match-head-commit=*) sha=${1#*=} ;;
        --squash|-s) squash=1 ;;
        --admin) refuse "--admin overrides GitHub's checks: remove it." ;;
        --auto) refuse "--auto would merge later, without this gate seeing the PR again: remove it, and run the merge again once everything is green." ;;
        -R|--repo) [ $# -ge 2 ] || refuse "--repo without a repository."; repo_arg=$2; shift ;;
        --repo=*) repo_arg=${1#*=} ;;
        -*) ;;
        *) [ -z "$pr" ] && pr=$1 ;;
    esac
    shift
done

case "$pr" in
    ''|*[!0-9]*) refuse "give the PR number: gh pr merge <n> --squash --match-head-commit <sha>." ;;
esac
[ "$squash" = 1 ] || refuse "the merge is done with --squash."
printf '%s' "$sha" | grep -Eq '^[0-9a-f]{40}$' \
    || refuse "--match-head-commit <sha> is missing (the full sha of the reviewed head commit)."

command -v gh >/dev/null 2>&1 || refuse "gh not found: install it, or leave the merge to the user."
command -v jq >/dev/null 2>&1 || refuse "jq not found: install it, or leave the merge to the user."

# {owner}/{repo}: gh reads it from the folder's remote, without GraphQL (unlike gh repo view).
repo=$(gh api 'repos/{owner}/{repo}' --jq .full_name 2>/dev/null) || unreadable "the repository with gh"
# The reads below target the folder's repository: a --repo to another repository isn't checked.
[ -z "$repo_arg" ] || [ "$repo_arg" = "$repo" ] || refuse "--repo $repo_arg is not this folder's repository ($repo): run the merge from a checkout of $repo_arg."
view=$(gh api "repos/$repo/pulls/$pr" 2>/dev/null) || unreadable "PR #$pr with gh"

[ "$(printf '%s' "$view" | jq -r .state)" = open ] || refuse "PR #$pr is not open: nothing to merge, check the number."
[ "$(printf '%s' "$view" | jq -r .base.ref)" = main ] || hand_over "PR #$pr doesn't target main; Claude only merges into main."
head=$(printf '%s' "$view" | jq -r .head.sha)
[ "$head" = "$sha" ] || refuse "the PR's head commit is $head, not $sha: a push arrived since the review. Review that commit."

# The commit's checks: check runs (the latest of each name, GitHub's default filter) and external
# statuses (the latest state of each context).
# The answer first, with its own refusal: in a pipe, only jq's exit code would count.
pages=$(gh api "repos/$repo/commits/$sha/check-runs?per_page=100" --paginate --slurp 2>/dev/null) \
    || unreadable "the checks of commit $sha"
runs=$(printf '%s' "$pages" | jq -ce '[.[].check_runs[] | {name, status, conclusion}]' 2>/dev/null) \
    || unreadable "the checks of commit $sha"
statuses=$(gh api "repos/$repo/commits/$sha/status?per_page=100" --jq '[.statuses[] | {context, state}]' 2>/dev/null) \
    || unreadable "the statuses of commit $sha"
bad=$(printf '%s\n%s' "$runs" "$statuses" | jq -rs '
    (.[0][] | select(.status != "completed" or ((.conclusion // "") | IN("success", "neutral", "skipped") | not))
            | "\(.name): \(.status) \(.conclusion // "")"),
    (.[1][] | select(.state != "success") | "\(.context): \(.state)")')
[ -z "$bad" ] || refuse "some checks are not green on $sha:" "$bad" \
    "A check in progress or pending: wait for it to finish (gh pr checks $pr --watch). A failed or cancelled check: fix it, push, then wait for the new commit's CI."
for required in checks tests review; do
    printf '%s' "$runs" | jq -e --arg n "$required" \
        '[.[] | select(.name == $n and .conclusion == "success")] | length > 0' >/dev/null \
        || refuse "the \"$required\" check has not succeeded on $sha: wait for it to appear and finish (gh pr checks $pr --watch)."
done

risks=$(printf '%s' "$view" | jq -r '[.labels[].name | select(startswith("risk:"))] | join(" ")')
case "$risks" in
    risk:low|risk:medium) ;;
    '') hand_over "the PR has no risk label: the CI review didn't rate it, and the label isn't set by hand." ;;
    *) hand_over "risk label \"$risks\": only a risk:low or risk:medium PR is merged without a human (a risk:sensitive PR touches access, data, files or the CI, or keeps an important finding closed by a mere reply)." ;;
esac

# Every page first (--slurp): with --jq, `last` would only see the last comment of each page.
comment_pages=$(gh api "repos/$repo/issues/$pr/comments" --paginate --slurp 2>/dev/null) \
    || unreadable "the PR's comments"
comments=$(printf '%s' "$comment_pages" | jq -ce '[.[][] | .body // ""]' 2>/dev/null) \
    || unreadable "the PR's comments"
summary=$(printf '%s' "$comment_pages" \
    | jq -r '[.[][] | select(.user.login == "github-actions[bot]" and ((.body // "") | startswith("## Claude review")))] | last | .body // ""' 2>/dev/null) \
    || unreadable "the Claude review summary"
printf '%s' "$summary" | grep -q "Commit $sha" \
    || refuse "the Claude review summary is not the one for commit $sha: wait for its review to finish (\"review\" check)."

files=$(gh api "repos/$repo/pulls/$pr/files" --paginate --jq '.[] | .filename, (.previous_filename // empty)' 2>/dev/null) \
    || unreadable "the PR's files"
patterns=$(gh api "repos/$repo/contents/.github/sensitive-paths.txt?ref=main" --jq .content 2>/dev/null | base64 -d 2>/dev/null \
    | sed -e '/^#/d' -e '/^$/d')
[ -n "$patterns" ] || unreadable ".github/sensitive-paths.txt on main"
patterns_file=$(mktemp) || refuse "mktemp failed: try again."
trap 'rm -f "$patterns_file"' EXIT
printf '%s\n' "$patterns" > "$patterns_file"
sensitive=$(printf '%s\n' "$files" | grep -E -f "$patterns_file")
[ -z "$sensitive" ] || hand_over "the PR touches sensitive paths (list on main):" "$sensitive"

behind=$(gh api "repos/$repo/compare/main...$sha" --jq .behind_by 2>/dev/null) \
    || unreadable "the comparison of the branch with main"
[ "$behind" = 0 ] || refuse "the branch is $behind commit(s) behind main: merge main into the branch and push, then wait for the CI and the review on the new commit."

# A cancelled or skipped run says nothing (two close pushes on main cancel the first one): the latest of
# the others is what counts.
main_ci=$(gh run list --branch main --workflow ci.yaml --event push --limit 10 --json status,conclusion \
    --jq '[.[] | select(.conclusion != "cancelled" and .conclusion != "skipped")] | first | "\(.status) \(.conclusion)"' 2>/dev/null) \
    || unreadable "main's CI"
case "$main_ci" in
    "completed success") ;;
    completed*) refuse "the latest CI run on main failed ($main_ci): repair main first (a fix PR), then run the merge again." ;;
    *) refuse "main's CI is still running ($main_ci): try again when it has finished." ;;
esac

# A report is a comment whose body starts with its marker: a comment that quotes it further down (a
# reply, an instruction) isn't one.
has_report() { printf '%s' "$comments" | jq -e --arg m "<!-- local-review:$1 -->" 'any(.[]; startswith($m))' >/dev/null; }
has_report code || refuse "the /code-review report is not published on the PR: publish it as a comment whose first line is <!-- local-review:code -->."
has_report security || refuse "the /security-review report is not published on the PR: publish it as a comment whose first line is <!-- local-review:security -->."
ui_files=$(printf '%s\n' "$files" | grep -E "$UI_PATTERN" | sort -u)
if [ -n "$ui_files" ]; then
    has_report ux || refuse "the display changes and the /ux-review report is not published on the PR: publish it as a comment whose first line is <!-- local-review:ux -->, ending with Commit <sha>."
    ux_report=$(printf '%s' "$comments" | jq -r '[.[] | select(startswith("<!-- local-review:ux -->"))] | last // ""' 2>/dev/null) \
        || unreadable "the /ux-review report"
    ux_sha=$(printf '%s' "$ux_report" | grep -oE 'Commit [0-9a-f]{40}' | tail -n 1 | cut -d' ' -f2)
    [ -n "$ux_sha" ] || refuse "the latest /ux-review report doesn't name the reviewed commit: publish a report ending with \"Commit <sha>\"."
    if [ "$ux_sha" != "$sha" ]; then
        changed=$(gh api "repos/$repo/compare/$ux_sha...$sha" \
            --jq 'if .status != "ahead" and .status != "identical" then "<diverged>"
                  elif (.files | length) >= 300 then "<truncated>"
                  else .files[].filename end' 2>/dev/null) \
            || unreadable "the comparison of the UX review's commit ($ux_sha) with the head commit"
        [ "$changed" != "<diverged>" ] || refuse "the UX review's commit ($ux_sha) is not an ancestor of the head commit: run /ux-review again and publish a new report."
        # GitHub lists only 300 files: beyond that, the gate can't judge.
        [ "$changed" != "<truncated>" ] || refuse "more than 300 files changed since the UX review's commit ($ux_sha): run /ux-review again and publish a new report."
        ui_list=$(mktemp) || refuse "mktemp failed: try again."
        printf '%s\n' "$ui_files" > "$ui_list"
        stale=$(printf '%s\n' "$changed" | sort -u | comm -12 - "$ui_list")
        rm -f "$ui_list"
        [ -z "$stale" ] || refuse "the display has changed since the UX review's commit ($ux_sha): run /ux-review again and publish a new report." "$stale"
    fi
fi

exit 0
