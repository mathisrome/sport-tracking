#!/bin/sh
# Tests of .claude/bin/heavy-queue on two temporary checkouts sharing one queue: one command at a
# time, exit codes, the turn a checkout keeps, and the turns that free themselves.
#
#   sh .claude/hooks/tests/heavy-queue.test.sh
set -u

queue="$(cd "$(dirname "$0")/../../bin" && pwd)/heavy-queue"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
git init -q "$tmp/a"
git -C "$tmp/a" -c user.email=t@example.com -c user.name=t commit -q --allow-empty -m init
git -C "$tmp/a" worktree add -q "$tmp/b" 2>/dev/null
a() { (cd "$tmp/a" && "$queue" "$@"); }
b() { (cd "$tmp/b" && "$queue" "$@"); }
# with <VAR=value> <a|b> <arguments...>: in a subshell, since a variable set before a function call
# stays set after it in some shells.
with() { (export "$1"; shift; "$@"); }

failures=0
is() { # is <description> <expected> <got>
    if [ "$2" = "$3" ]; then echo "ok: $1"; else echo "FAIL: $1 (got \"$3\", expected \"$2\")"; failures=$((failures + 1)); fi
}

a run sh -c 'exit 3' 2>/dev/null; is "run: exits with the command's code" 3 $?
a run no-such-command 2>/dev/null; is "run: command not found" 127 $?
is "run: the turn is given back" "Turn: free" "$(b status)"

# Five at once from two worktrees: each writes its start and its end, never interleaved.
for i in 1 2 3 4 5; do
    if [ $((i % 2)) = 0 ]; then side=a; else side=b; fi
    $side run sh -c "echo start >> '$tmp/log'; sleep 0.3; echo end >> '$tmp/log'" 2>/dev/null &
done
wait
is "run: one at a time across worktrees" "start end start end start end start end start end" "$(tr '\n' ' ' < "$tmp/log" | sed 's/ $//')"

a acquire "UX review" >/dev/null; is "acquire: takes a free turn" 0 $?
with HEAVY_QUEUE_WAIT=1 b acquire "UX review" >/dev/null 2>&1; is "acquire: another checkout waits, then says to try again" 75 $?
is "status: who has it, who waits" "Turn: UX review (a), for 0 min
Waiting: UX review (b)" "$(b status)"
is "run: the checkout that keeps the turn doesn't wait" done "$(a run echo done)"
is "run inside a kept turn doesn't give it back" "Turn: UX review (a), for 0 min" "$(a status | head -n 1)"
b release
is "release: another checkout's turn stays" "Turn: UX review (a), for 0 min" "$(a status)"
a release
is "release: gives the turn back" "Turn: free" "$(a status)"

a acquire "UX review" >/dev/null
sleep 2
is "acquire: a turn not renewed frees itself" done "$(with HEAVY_QUEUE_KEEP=1 b run echo done 2>/dev/null)"

# A command run in a kept turn keeps it: past its time limit, and past a release.
a acquire "UX review" >/dev/null
(a run sh -c "sleep 3; echo first >> '$tmp/order'") &
sleep 1
a release
with HEAVY_QUEUE_KEEP=1 b run sh -c "echo second >> '$tmp/order'" 2>/dev/null
wait
is "release: waits for the commands still running" "first second" "$(tr '\n' ' ' < "$tmp/order" | sed 's/ $//')"
is "release: then the turn is free" "Turn: free" "$(a status)"

# The Stop hook only gives back its own session's turn, and leaves the ones waiting.
(export CLAUDE_CODE_SESSION_ID=s1; a acquire "UX review" >/dev/null)
echo '{"session_id":"s2"}' | a release --hook
is "release --hook: another session's turn stays" "Turn: UX review (a), for 0 min" "$(a status)"
(export CLAUDE_CODE_SESSION_ID=s2; with HEAVY_QUEUE_WAIT=1 b acquire "UX review" >/dev/null 2>&1)
echo '{"session_id":"s2"}' | b release --hook
is "release --hook: a waiting acquire keeps its place" "Waiting: UX review (b)" "$(b status | tail -n 1)"
b release
echo '{"session_id":"s1"}' | a release --hook
is "release --hook: gives back its session's turn" "Turn: free" "$(a status)"

# A killed `run` (kill -9: no handler): its command still counts, then the others go.
(cd "$tmp/a" && exec "$queue" run sh -c "sleep 3; echo killed >> '$tmp/order'") &
pid=$!
sleep 1
kill -9 "$pid"
wait "$pid" 2>/dev/null
b run sh -c "echo next >> '$tmp/order'" 2>/dev/null
is "run: killed, the turn waits for its command, then frees itself" "killed next" "$(tail -n 2 "$tmp/order" | tr '\n' ' ' | sed 's/ $//')"

# Unusable states: a pid reused by another process (after a restart), and a file of another shape.
state="$tmp/a/.git/heavy-queue/state.json"
echo '{"turn":{"id":"run 1","checkout":"/x","session":"","label":"old","kept":0,"seen":0,"since":0,"procs":[{"pid":1,"start":"long ago"}]},"waiting":[]}' > "$state"
is "a reused pid doesn't hold the turn" "Turn: free" "$(a status)"
echo '[]' > "$state"
is "a state of another shape starts afresh" "Turn: free" "$(a status)"

(cd "$tmp/a" && exec "$queue" run sleep 20) &
pid=$!
sleep 1
kill -TERM "$pid"
wait "$pid"
is "run: a signal reaches the command" 143 $?
is "run: the turn is given back after a signal" "Turn: free" "$(b status)"

"$queue" bogus 2>/dev/null; is "unknown mode" 64 $?

if [ "$failures" -eq 0 ]; then echo "All cases pass."; else echo "$failures case(s) failed."; exit 1; fi
