#!/usr/bin/env bash
# Lists, read-only, the user stories already open on GitHub (label `user-story`), so that /besoin
# builds on them: not creating again what is already asked for, and declaring a dependency
# ("blocked by") on an existing story.
#
# Usage: list-stories.sh [<issue number>]
#   no argument: one line per open story: "#<number> <title>"
#   a number: the title, state, labels and full body of that issue
#
# Variable: SPORT_TRACKING_REPO (mathisrome/sport-tracking).
set -euo pipefail

REPO="${SPORT_TRACKING_REPO:-mathisrome/sport-tracking}"

if (( $# > 1 )); then
  echo "Usage: list-stories.sh [<issue number>]" >&2
  exit 1
fi

if (( $# == 1 )); then
  number="${1#\#}"
  [[ "$number" =~ ^[0-9]+$ ]] || { echo "Invalid issue number: $1" >&2; exit 1; }
  gh issue view "$number" --repo "$REPO" --json number,title,state,labels,body \
    --jq '"#\(.number) \(.title)\nState: \(.state | ascii_downcase)\nLabels: \([.labels[].name] | join(", "))\n\n\(.body)"'
  exit 0
fi

gh issue list --repo "$REPO" --label user-story --state open --limit 500 \
  --json number,title --jq 'sort_by(.number)[] | "#\(.number) \(.title)"'
