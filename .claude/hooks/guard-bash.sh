#!/bin/sh
# Claude Code PreToolUse hook (Bash): refuses what git doesn't see, and says what to run instead.
# - PHP, Composer, bin/console, bin/phpunit, bin/changed-lines-coverage and vendor/bin/ run in the php
#   container, not on the host;
# - the schema changes through migrations, never doctrine:schema:update;
# - nothing that skips the git hooks (--no-verify, commit -n, -c core.hooksPath=..., git config
#   core.hooksPath or an alias, GIT_CONFIG_*, CLAUDECODE or CLAUDE_CODE_REMOTE changed or removed): they are what refuses a
#   commit on main, a branch outside the format, a push to main and a display commit without a UX
#   review (.githooks/pre-commit, .githooks/pre-push), reading the real repository;
# - no `gh pr create` when the display changed without a passed UX review (ux-review-gate.sh);
# - the UX review is only recorded (ux-review-gate.sh --mark) by the ux-reviewer subagent of
#   /ux-review, which doesn't see the conversation that wrote the code;
# - `gh pr merge` goes through merge-gate.sh (the merge rule of CLAUDE.md, read on GitHub), and so does
#   its REST equivalent for cloud sessions, which have no GraphQL (`gh api -X PUT
#   repos/<repo>/pulls/<n>/merge -f merge_method=squash -f sha=<sha>`); no other merge through the
#   API, no auto-merge, no risk label set by hand;
# - no release, no manual workflow run, no tag through the API: Claude doesn't deploy, and tags and
#   releases are a human's call;
# - no hand edit (redirection, tee, sed -i, cp...) of the files listed by protected-files.sh (lock
#   files, .env files, config/secrets/, security.yaml, bundles.php), with the reason for each.
# Only the head of each command counts: heredoc bodies are removed, and a quoted string (a commit
# message, a PR body) becomes one inert word. Exceptions: a merge (`gh pr merge` or
# `pulls/<n>/merge`), recording the UX review and setting CLAUDE_CODE_REMOTE are also searched for
# inside strings (bash -c), not in heredoc bodies.
set -u

command -v jq >/dev/null || { echo "Command refused: jq is missing, the command cannot be checked (install jq)." >&2; exit 2; }
input=$(cat)
GUARD_CMD=$(printf '%s' "$input" | jq -r '.tool_input.command // empty')
GUARD_CWD=$(printf '%s' "$input" | jq -r '.cwd // empty')
# Only present when the call comes from a subagent (or a session started with --agent).
GUARD_AGENT=$(printf '%s' "$input" | jq -r '.agent_type // empty')
[ -n "$GUARD_CMD" ] || exit 0
GUARD_HOOKS=$(cd "$(dirname "$0")" && pwd)
# Protected files and their reason, one "path<tab>reason" line each: the same list as Claude Code's
# write hook.
GUARD_PROTECTED=$("$GUARD_HOOKS/protected-files.sh" --list)
export GUARD_CMD GUARD_CWD GUARD_HOOKS GUARD_AGENT GUARD_PROTECTED

exec perl -CSD -Mutf8 - <<'PERL'
use strict;
use warnings;
use Encode qw(decode_utf8);

my $cmd = decode_utf8($ENV{GUARD_CMD});
my $cwd = $ENV{GUARD_CWD} ne '' ? $ENV{GUARD_CWD} : '.';
my $rule = "Rule: CLAUDE.md (\"Before saying it's done\") and docs/pr-workflow.md.";

sub deny { print STDERR "Command refused: $_\n" for @_; exit 2 }

# Heredoc bodies (the line that opens one stays).
$cmd =~ s/(<<-?\s*(['"]?)(\w+)\2[^\n]*\n).*?^[ \t]*\3[ \t]*$/$1/gms;

# What hides in a string (bash -c '...', sh -c, eval) escapes the reading of command heads below. Two
# things are therefore searched for everywhere, outside heredocs: a `gh pr merge` (if it isn't at the
# head of a command, where the gate sees it, it is refused after the loop), recording the UX review and
# setting CLAUDE_CODE_REMOTE.
# Counted: a merge checked at the head of a command doesn't cover a second one hidden elsewhere.
my $merge_anywhere = () = $cmd =~ m{\bpr['"\s]+merge\b|pulls/\d+/merge\b}g;
my $merge_seen = 0;
# Auto-merge (GraphQL or the cloud session's ccr route) and a GraphQL merge, wherever they are: the
# gate wouldn't see the PR again at merge time.
deny("a merge goes through gh pr merge or gh api -X PUT .../pulls/<n>/merge, both checked by merge-gate.sh; never auto-merge.", $rule)
    if $cmd =~ m{auto_merge|mergePullRequest|enablePullRequestAutoMerge};
# A tag or a release created through the API, wherever it is. A plain read (gh api without a write
# flag) passes.
deny("no tag or release through the API: Claude doesn't deploy, and tags and releases are a human's call.")
    if $cmd =~ m{git/(?:refs|tags)\b|/releases\b|\b(?:createRef|updateRef|createRelease)\b}
       && $cmd =~ m{(?:^|\s)(?:-[XfFd]\S*|--(?:method|field|raw-field|input|data\S*|request)\b)|\bmutation\b};
# gh's token would allow all of these calls outside gh (curl...).
deny("gh's token doesn't leave gh: go through gh itself.")
    if $cmd =~ /\bgh['"\s]+auth['"\s]+token\b/;
# CLAUDE_CODE_REMOTE=true makes the UX review gate only warn: searched in the whole command outside
# heredocs (like the merge and --mark above: a best effort, merge-gate.sh stays the lock), quoted
# strings included (bash -c '...'), for an assignment or a command that sets or removes it. A read
# ("$CLAUDE_CODE_REMOTE", [ $CLAUDE_CODE_REMOTE = true ]) passes; a quoted text naming the variable
# with = or after export/unset (a grep pattern, a commit message) is refused too: reword it.
deny("CLAUDE_CODE_REMOTE tells the hooks the session runs in the cloud: don't set, change or remove it.")
    if $cmd =~ /(?<![\$\w])CLAUDE_CODE_REMOTE\s*\+?=/ || $cmd =~ /\$\{CLAUDE_CODE_REMOTE:?=/
       || $cmd =~ /\b(?:unset|export|declare|typeset|readonly|local|read|printf\s+-v|env\b[^;&|]*-u)\b[^;&|]*?\bCLAUDE_CODE_REMOTE\b/;
deny("only /ux-review records the UX review (ux-review-gate.sh --mark, from its ux-reviewer subagent), "
     . "and the ux-review-ok marker isn't touched by hand.")
    if $ENV{GUARD_AGENT} ne 'ux-reviewer'
       && ($cmd =~ /ux-review-gate\.sh['"\s]+--mark\b/ || $cmd =~ /ux-review-ok/);

# Files Claude doesn't edit by hand, read from protected-files.sh (which also refuses writing them with
# Write or Edit), with the reason for each. A name is compared whole: `.env` doesn't cover `.env.test`.
# A name ending in `/` is a folder and covers every file under it.
my %protected_why = map { split /\t/, $_, 2 } grep { /\t/ } split /\n/, decode_utf8($ENV{GUARD_PROTECTED});
deny("protected-files.sh returned no list: check that it exists and is executable.") unless %protected_why;
my $protected_names = join '|',
    map { m{/$} ? quotemeta($_) . '\S+' : join('[^\s/]*', map { quotemeta } split /\*/, $_, -1) }
    sort { length $b <=> length $a } keys %protected_why;
my $protected = qr{(?:\S*/)?(?<protected>$protected_names)(?=\s|$)};
# The list entry a matched path falls under (itself, or the folder that holds it).
sub protected_entry {
    my ($hit) = @_;
    return $hit if exists $protected_why{$hit};
    for my $name (grep { /\*/ } keys %protected_why) {
        my $re = join '[^/]*', map { quotemeta } split /\*/, $name, -1;
        return $name if $hit =~ /^$re$/;
    }
    my ($dir) = grep { m{/$} && index($hit, $_) == 0 } keys %protected_why;
    return $dir;
}
# Quoted strings, in a single pass (the first one opened wins): their spaces and special characters
# become private-use characters, so that they neither start nor split any command.
$cmd =~ s{'([^']*)'|"((?:\\.|[^"\\])*)"}{
    my $s = $1 // $2;
    $s =~ s/\s/\x{E000}/g;
    $s =~ s/[;&|(){}`\$<>]/\x{E001}/g;
    $s;
}gse;

for my $seg (split /&&|\|\||[;&|\n(){}`]|\$\(/, $cmd) {
    $seg =~ s/^\s+|\s+$//g;
    # The git hooks only recognise a Claude session by CLAUDECODE=1, and follow git's configuration:
    # neither is changed on the fly (prefix, unset, env -u, export, git config).
    deny("CLAUDECODE tells the git hooks the command comes from Claude: don't change or remove it.")
        if $seg =~ /(?:^|\s)CLAUDECODE=/ || $seg =~ /^(?:unset|env)\b.*\bCLAUDECODE\b/;
    deny("git configuration passed through the environment (GIT_CONFIG_*) can skip the git hooks.")
        if $seg =~ /\bGIT_CONFIG_(?:COUNT|KEY_\d+|VALUE_\d+|PARAMETERS|GLOBAL|SYSTEM|NOSYSTEM)\b/;
    deny("core.hooksPath and git aliases can skip the git hooks: don't change them.")
        if $seg =~ /^git\b.*\bconfig\b.*\b(?:core\.hookspath|alias\.)/i
           || $seg =~ /^git\b.*-c\s*alias\./i;
    $seg =~ s/^(?:\w+=\S*\s+)+//;
    # Wrappers that run the next word as the command (env git…, command gh…, nohup git…), and an
    # absolute or relative path to a guarded tool (/usr/bin/git): the rules below read the tool itself.
    1 while $seg =~ s{^(?:env(?:\s+(?:-\S+|\w+=\S*))*|command(?:\s+-\S+)*|builtin|exec(?:\s+-\S+)*|nice(?:\s+-n\s*\S+|\s+-\S+)*|nohup|time(?:\s+-\S+)*|sudo(?:\s+-\S+)*|xargs(?:\s+-\S+)*|timeout(?:\s+-\S+)*\s+\S+|stdbuf(?:\s+-\S+)*)\s+}{};
    $seg =~ s{^(?:\S*/)(git|gh|php|composer)(?=\s|$)}{$1};
    next if $seg eq '';

    deny("no PHP or Composer on the host, everything runs in Docker.",
         "Run: docker compose exec php <command> (see docs/dev-environment.md).")
        if $seg =~ m{^(?:\./)?(?:php|composer|bin/(?:console|phpunit|changed-lines-coverage)|vendor/bin/[\w-]+)(?:\s|$)};

    deny("the schema changes through a migration (make:migration then doctrine:migrations:migrate), never doctrine:schema:update.")
        if $seg =~ m{(?:^|\s)\S*console\s+doctrine:schema:update};

    deny("only /ux-review records the UX review, from its fresh-context subagent (ux-reviewer). "
         . "Run /ux-review: it records it when no important finding is left.")
        if $seg =~ m{(?:^|\s)\S*ux-review-gate\.sh\s+--mark\b} && $ENV{GUARD_AGENT} ne 'ux-reviewer';

    if ($seg =~ /(?:^|\s|\d)>>?\s*$protected/
        || $seg =~ /^tee\b.*\s$protected/
        || ($seg =~ /^(?:sed|perl)\b.*\s(?:-[a-zA-Z]*i|--in-place)/ && $seg =~ /\s$protected/)
        || $seg =~ /^(?:cp|mv|install|ln|truncate|rsync)\b.*\s$protected\s*$/
        || $seg =~ /^dd\b.*\sof=$protected/) {
        my $entry = protected_entry($+{protected});
        deny("$entry is protected. Reason: $protected_why{$entry}");
    }

    # The merge: the gate reads the PR on GitHub and refuses what CLAUDE.md leaves to a human.
    if ($seg =~ /^gh\b.*?\bpr\s+merge\b(.*)$/s) {
        $merge_seen++;
        my @args = grep { $_ ne '' } split /\s+/, $1;
        s/\x{E000}/ /g, s/\x{E001}//g for @args;
        system("$ENV{GUARD_HOOKS}/merge-gate.sh", $cwd, @args);
        deny("merge-gate.sh doesn't run ($!): check that it exists and is executable.") if $? == -1;
        exit 2 if $? != 0;
        next;
    }
    # The REST merge, for a session without GraphQL: translated into gh pr merge arguments for the gate.
    # Only -X/--method, the merge_method, sha, commit_title and commit_message fields, and --jq pass.
    if ($seg =~ m{^gh\b.*?\bapi\b} && $seg =~ m{pulls/(\d+)/merge\b}) {
        $merge_seen++;
        my @tok = grep { $_ ne '' } split /\s+/, $seg;
        s/\x{E000}/ /g, s/\x{E001}//g for @tok;
        shift @tok while @tok && $tok[0] ne 'api';
        shift @tok;
        my ($method, $path, %field) = ('');
        while (@tok) {
            my $t = shift @tok;
            if ($t =~ /^(?:-X|--method)(?:=?(.+))?$/) { $method = $1 // shift(@tok) // ''; }
            elsif ($t =~ /^(?:-[fF]|--field|--raw-field)(?:=?(.+))?$/) {
                my $kv = $1 // shift(@tok) // '';
                my ($k, $v) = split /=/, $kv, 2;
                deny("merge through the API: field \"$k\" not accepted (merge_method, sha, commit_title, commit_message).")
                    unless $k =~ /^(?:merge_method|sha|commit_title|commit_message)$/;
                $field{$k} = $v // '';
            }
            elsif ($t =~ /^(?:-q|--jq)$/) { shift @tok; }
            elsif ($t =~ /^-/) { deny("merge through the API: option \"$t\" not accepted."); }
            elsif (!defined $path) { $path = $t; }
            else { deny("merge through the API: extra argument \"$t\"."); }
        }
        $path //= '';
        my ($repo, $number) = $path =~ m{^/?repos/([^/]+/[^/]+)/pulls/(\d+)/merge$};
        deny("merge through the API: the expected path is repos/<owner>/<repo>/pulls/<n>/merge.") unless defined $repo;
        deny("merge through the API: the method is -X PUT.") unless uc($method) eq 'PUT';
        my @args = ($number);
        push @args, '--squash' if ($field{merge_method} // '') eq 'squash';
        push @args, '--match-head-commit', $field{sha} if defined $field{sha};
        push @args, '--repo', $repo;
        system("$ENV{GUARD_HOOKS}/merge-gate.sh", $cwd, @args);
        deny("merge-gate.sh doesn't run ($!): check that it exists and is executable.") if $? == -1;
        exit 2 if $? != 0;
        next;
    }
    deny("the risk label is set by the CI review (claude-review.yaml), never by hand.")
        if $seg =~ /^gh\b/ && $seg =~ /risk:/i
           && ($seg =~ /--(?:add|remove)-label\b/
               || $seg =~ /\blabel\s+(?:create|edit|delete|clone)\b/
               || ($seg =~ /^gh\s+api\b/ && $seg =~ /labels/ && $seg =~ /(?:^|\s)(?:-[XfF]\S*|--(?:method|field|raw-field|input)\b)/));
    deny("a release or a manual workflow run is a human's call: Claude doesn't deploy, and tags and releases are left to a human.")
        if $seg =~ /^gh\b.*?\b(?:release\s+(?:create|edit|delete|upload)|workflow\s+(?:run|enable|disable))\b/;

    # gh pr create, its alias gh pr new, and the global options before pr (gh -R repo pr create). gh
    # reads the repository from the session's folder; the gate writes the instructions itself when it
    # refuses.
    if ($seg =~ /^gh\b.*?\bpr\s+(?:create|new)\b/) {
        system("$ENV{GUARD_HOOKS}/ux-review-gate.sh", '--check', $cwd);
        deny("ux-review-gate.sh doesn't run ($!): check that it exists and is executable.") if $? == -1;
        exit 2 if ($? >> 8) == 2;
        next;
    }

    next unless $seg =~ /^git\b(.*?)\b(commit|push)\b(.*)$/s;
    my ($opts, $verb, $args) = ($1, $2, $3);
    deny("-c core.hooksPath skips the git hooks. Fix what they report.")
        if $opts =~ /-c\s*\S*hookspath/i;
    deny("--no-verify skips the git hooks. Fix what they report.")
        if $args =~ /(?:^|\s)--no-verify\b/ || ($verb eq 'commit' && $args =~ /(?:^|\s)-n(?:\s|$)/);
}
deny("a merge (gh pr merge, gh api .../pulls/<n>/merge) goes through the merge gate: run it at the head of a command, not in a string, a subshell or another tool "
     . "(a commit message that quotes it is written in a heredoc).", $rule)
    if $merge_anywhere > $merge_seen;
exit 0
PERL
