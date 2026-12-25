#!/bin/sh
# Puts Claude's code review and security review together, for claude-review.yaml.
#
#   review-verdict.sh <folder> <head commit> <summary file>
#     The folder holds code.json and security.json (the reviews' answers), sensitive.txt and watched.txt
#     (risk.sh paths). Writes the pull request's summary comment, and prints "<risk> <important findings
#     still open>". The merge gate reads the comment's first line and its "Commit <sha>".
#     Exit code 1 when an answer is missing or unreadable: a review that didn't answer lets nothing through.
set -u

dir=$1 sha=$2 summary=$3
here=$(cd "$(dirname "$0")" && pwd)

for review in code security; do
    jq -e '(.important_findings | type == "number") and (.answered_important | type == "number") and (.summary | type == "string")' \
        "$dir/$review.json" > /dev/null 2>&1 \
        || { echo "::error::The $review review gave no readable answer: re-run its job." >&2; exit 1; }
done

sum() { jq -s "map(.$1) | add" "$dir/code.json" "$dir/security.json"; }
important=$(sum important_findings)
answered=$(sum answered_important)
# Without a readable level, risk.sh gives `sensitive`; so does a failure of risk.sh itself.
risk=$(sh "$here/risk.sh" level "$(jq -r '.risk // ""' "$dir/code.json")" "$dir" "$answered") || risk=sensitive

list() { sed 's/.*/- `&`/' "$1"; }
{
    printf '## Claude review\n\n**Risk: %s**\n' "$risk"
    if [ -s "$dir/sensitive.txt" ]; then
        printf '\nSensitive paths touched:\n'
        list "$dir/sensitive.txt"
    fi
    if [ -s "$dir/watched.txt" ]; then
        printf '\nWatched paths touched (never `low`, level chosen by the review from the change):\n'
        list "$dir/watched.txt"
    fi
    if [ "$answered" -gt 0 ]; then
        printf '\n%s important finding(s) closed by a reply, without a fix: a human decides.\n' "$answered"
    fi
    printf '\n### Code\n\n'
    jq -r .summary "$dir/code.json"
    printf '\n### Security\n\n'
    jq -r .summary "$dir/security.json"
    printf '\n<sub>Commit %s</sub>\n' "$sha"
} > "$summary"

echo "$risk $important"
