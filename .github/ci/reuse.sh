#!/bin/sh
# Tells ci.yaml which checks already passed on this exact content, so a merge doesn't run them again.
#
#   reuse.sh <owner/repo> <ref> <commit sha>
#
# Writes one word on standard output, and its reason on standard error:
# - `none`:  run everything;
# - `tests`: on main, the commit has the same content as the pull request it comes from, and that pull
#   request's CI passed: `tests` is reused. Not `checks`: it runs on main to refresh the caches the
#   pull requests start from (dev image, vendor/, php-cs-fixer), and it is the cheaper job.
#
# At the slightest doubt (unreadable answer, pull request retargeted, cancelled run), the answer is
# `none`: being wrong costs one run too many, never a missed check.
set -u

repo=${1:-}
ref=${2:-}
sha=${3:-}
delay=${REUSE_DELAY:-5}

answer() { echo "$2" >&2; echo "$1"; exit 0; }

printf '%s' "$repo" | grep -Eq '^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$' || answer none "Unreadable repository ($repo): run everything."
printf '%s' "$sha" | grep -Eq '^[0-9a-f]{40}$' || answer none "Unreadable commit ($sha): run everything."
[ "$ref" = refs/heads/main ] || answer none "$ref is not main: run everything."

# Reads GitHub's API, in three attempts: the runner's connection can be flaky.
read_api() {
    for attempt in 1 2 3; do
        gh api "repos/$repo/$1" --jq "$2" 2>/dev/null && return 0
        [ "$attempt" = 3 ] || sleep "$delay"
    done
    return 1
}

# The pull request this commit is the result of. Right after the merge, GitHub can take a few seconds
# to attach it to the commit.
pr=''
for attempt in 1 2 3; do
    pr=$(read_api "commits/$sha/pulls" \
        '[.[] | select(.merged_at != null and .base.ref == "main" and .merge_commit_sha == "'"$sha"'")]
         | if length == 1 then "\(.[0].number) \(.[0].head.sha)" else "" end') \
        || answer none "Cannot read the pull request of $sha: run everything."
    [ -z "$pr" ] || break
    [ "$attempt" = 3 ] || sleep "$delay"
done
[ -n "$pr" ] || answer none "$sha does not come from a merged pull request: run everything."
number=${pr% *}
head=${pr#* }

# A pull request's CI tests its merge with its base of the moment, not its head commit. Both have the
# same content when the branch contains that base: that is the case when the branch contains the main
# commit right before the merge, and the pull request always targeted main (GitHub retargets a stacked
# pull request by itself when its base branch is merged and deleted, without re-running the CI).
commit=$(read_api "git/commits/$sha" '"\(.tree.sha) \(.parents[0].sha)"') || answer none "Cannot read $sha: run everything."
tree=${commit% *}
parent=${commit#* }
head_tree=$(read_api "git/commits/$head" '.tree.sha') || answer none "Cannot read $head: run everything."
[ -n "$tree" ] && [ "$tree" = "$head_tree" ] || answer none "main's content differs from pull request #$number's: run everything."
behind=$(read_api "compare/$parent...$head" '.behind_by') || answer none "Cannot compare pull request #$number with main: run everything."
[ "$behind" = 0 ] || answer none "Pull request #$number did not contain the latest main ($behind commit(s) behind): run everything."
retargeted=$(read_api "issues/$number/events?per_page=100" 'if length >= 100 then "too many" else [.[] | select(.event == "base_ref_changed" or .event == "automatic_base_change_succeeded")] | length end') \
    || answer none "Cannot read the history of pull request #$number: run everything."
[ "$retargeted" = 0 ] || answer none "Pull request #$number changed its base, or its history is too long: run everything."

# Every run of this head commit, without exception: a cancelled run may hide the only one that targeted main.
runs=$(read_api "actions/workflows/ci.yaml/runs?event=pull_request&head_sha=$head&per_page=100" \
    'if (.workflow_runs | length) == 0 then "no run"
     elif all(.workflow_runs[]; .status == "completed" and .conclusion == "success") then "ok"
     else "a cancelled, running or failed run" end') \
    || answer none "Cannot read the CI of pull request #$number: run everything."
[ "$runs" = ok ] || answer none "The CI of pull request #$number did not fully pass on $head ($runs): run everything."

answer tests "Same content as pull request #$number, whose CI passed: tests are not run again."
