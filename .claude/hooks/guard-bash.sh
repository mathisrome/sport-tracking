#!/bin/sh
# Claude Code PreToolUse hook (Bash): refuses what git doesn't see, and says what to run instead.
# - PHP, Composer, bin/console, bin/phpunit, bin/changed-lines-coverage, bin/merge-coverage and
#   vendor/bin/ run in the php container, not on the host;
# - the schema changes through migrations, never doctrine:schema:update;
# - nothing that skips the git hooks (--no-verify, commit -n, -c core.hooksPath=..., git config
#   core.hooksPath or an alias, GIT_CONFIG_*, CLAUDECODE changed or removed): they are what refuses a
#   commit on main, a branch outside the format and a push to main (.githooks/pre-commit,
#   .githooks/pre-push), reading the real repository;
# - the whole PHPUnit suite (parallel-tests.sh included) and any browser test wait for their turn (.claude/bin/heavy-queue run),
#   and the whole browser suite stays on GitHub: several sessions at once overloaded the machine;
# - the UX review is only recorded (ux-review-gate.sh --mark) by the ux-reviewer subagent of
#   /ux-review, which doesn't see the conversation that wrote the code;
# - `gh pr merge` goes through the UX review gate (a passed review of the current display) and
#   merge-gate.sh (the merge rule of CLAUDE.md, read on GitHub); no merge
#   through the API, no auto-merge, no risk label set by hand;
# - no release, no manual workflow run, no tag through the API: Claude doesn't deploy, and tags and
#   releases are a human's call;
# - no hand edit (redirection, tee, sed -i, cp...) of the files listed by protected-files.sh (lock
#   files, .env files, config/secrets/, security.yaml, bundles.php), with the reason for each.
# Only the head of each command counts: heredoc bodies are removed, and a quoted string (a commit
# message, a PR body) becomes one inert word. Exceptions: a merge (`gh pr merge` or
# `pulls/<n>/merge`) and recording the UX review are also searched for inside strings (bash -c), not in
# heredoc bodies.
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
my $rule = "Rule: CLAUDE.md (\"Before saying it's done\") and .claude/skills/follow-pr/SKILL.md.";

sub deny { print STDERR "Command refused: $_\n" for @_; exit 2 }

# Heredoc bodies (the line that opens one stays).
$cmd =~ s/(<<-?\s*(['"]?)(\w+)\2[^\n]*\n).*?^[ \t]*\3[ \t]*$/$1/gms;

# What hides in a string (bash -c '...', sh -c, eval) escapes the reading of command heads below. Two
# things are therefore searched for everywhere, outside heredocs: a merge (a `gh pr merge` that isn't
# at the head of a command, where the gate sees it, is refused after the loop) and recording the UX review.
# Counted: a merge checked at the head of a command doesn't cover a second one hidden elsewhere.
my $merge_anywhere = () = $cmd =~ m{\bpr['"\s]+merge\b}g;
my $merge_seen = 0;
# A merge through the API, which the gate wouldn't see: a PR's (pulls/<n>/merge) or a branch's
# (/merges). Read as written (a \n may follow in a string) and with the quotes dropped
# (pulls/"42"/merge); the number may be a variable.
(my $plain = $cmd) =~ s/['"\\]//g;
for my $text ($cmd, $plain) {
    deny("no merge through the API: a merge goes through gh pr merge, checked by merge-gate.sh "
         . "(a commit message that quotes it is written in a heredoc).", $rule)
        if $text =~ m{pulls/[^/\n]+/merge\b}
           || ($text =~ m{\bgh\b.*\bapi\b.*/merges?(?:[\s?;&|)'"\\]|$)}s
               && $text =~ m{\s(?:-[XfF]\S*|--(?:method|field|raw-field|input)\b)});
}
# Auto-merge (GraphQL or REST) and a GraphQL merge, wherever they are: the gate wouldn't see the PR
# again at merge time.
deny("a merge goes through gh pr merge, checked by merge-gate.sh; never auto-merge.", $rule)
    if $cmd =~ m{auto_merge|mergePullRequest|enablePullRequestAutoMerge};
# A tag or a release created through the API, wherever it is. A plain read (gh api without a write
# flag) passes.
deny("no tag or release through the API: Claude doesn't deploy, and tags and releases are a human's call.")
    if $cmd =~ m{git/(?:refs|tags)\b|/releases\b|\b(?:createRef|updateRef|createRelease)\b}
       && $cmd =~ m{(?:^|\s)(?:-[XfFd]\S*|--(?:method|field|raw-field|input|data\S*|request)\b)|\bmutation\b};
# gh's token would allow all of these calls outside gh (curl...).
deny("gh's token doesn't leave gh: go through gh itself.")
    if $cmd =~ /\bgh['"\s]+auth['"\s]+token\b/;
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
    # The queue (heavy-queue run) is one of them: remember that the command waits its turn.
    my $queued = 0;
    1 while ($seg =~ s{^\S*heavy-queue\s+run\s+}{} && ++$queued) || $seg =~ s{^(?:env(?:\s+(?:-\S+|\w+=\S*))*|command(?:\s+-\S+)*|builtin|exec(?:\s+-\S+)*|nice(?:\s+-n\s*\S+|\s+-\S+)*|nohup|time(?:\s+-\S+)*|sudo(?:\s+-\S+)*|xargs(?:\s+-\S+)*|timeout(?:\s+-\S+)*\s+\S+|stdbuf(?:\s+-\S+)*)\s+}{};
    $seg =~ s{^(?:\S*/)(git|gh|php|composer)(?=\s|$)}{$1};
    next if $seg eq '';

    deny("no PHP or Composer on the host, everything runs in Docker.",
         "Run: docker compose exec php <command> (see docs/dev-environment.md).")
        if $seg =~ m{^(?:\./)?(?:php|composer|bin/(?:console|phpunit|changed-lines-coverage|merge-coverage)|vendor/bin/[\w-]+)(?:\s|$)};

    deny("the schema changes through a migration (make:migration then doctrine:migrations:migrate), never doctrine:schema:update.")
        if $seg =~ m{(?:^|\s)\S*console\s+doctrine:schema:update};

    # Heavy checks, in a container or not, read inside sh -c '...' too.
    if ($seg =~ m{^(?:\S*/)?(?:docker|sh|bash|zsh)\b}) {
        (my $inner = $seg) =~ s/\x{E000}/ /g;
        my $turn = "Run it in the background (it may wait): .claude/bin/heavy-queue run <the same command>";
        # The CI's script, which starts the whole suite itself.
        while ($inner =~ m{([^\x{E001}]*?)\bparallel-tests\.sh\b}g) {
            next if $1 =~ /(?:^|\s)(?:cat|ls|head|tail|less|grep|sed|wc|stat|file)\s/;
            deny("the whole PHPUnit suite waits for its turn: one heavy check at a time on this machine.", $turn)
                if !$queued;
        }
        while ($inner =~ m{([^\x{E001}]*?)\bbin/phpunit\b([^\x{E001}]*)}g) {
            my ($before, $args) = ($1, $2);
            next if $before =~ /(?:^|\s)(?:cat|ls|head|tail|less|grep|sed|wc|stat|file)\s/;
            # Browser tests: only when asked for (phpunit.dist.xml), by path or with the `browser` test suite.
            my $filtered = $args =~ /(?:^|\s)--(?:filter|list-\S+)\b/;
            my $suite = $args =~ m{--testsuite\b(?:(?!\s--).)*\bbrowser\b};
            my @paths = $args =~ m{((?:\S*/)?tests(?:/Browser\S*|/?(?=\s|$)))}g;
            deny("the whole browser suite runs on GitHub (the CI's browser job), not on this machine.",
                 "Name the tests your change concerns (bin/phpunit tests/Browser/MenusTest.php); for PagesTest.php, add --filter with a role ('coach, fr').")
                if !$filtered && ($suite || grep { !m{tests/Browser/(?!PagesTest)\w+Test\.php$} } @paths);
            deny("browser tests wait for their turn: one heavy check at a time on this machine.", $turn)
                if !$queued && ($suite || grep { m{tests/Browser} } @paths);
            deny("the whole PHPUnit suite waits for its turn: one heavy check at a time on this machine.", $turn,
                 "While working, run only the tests concerned (a file, a folder or --filter): those don't wait.")
                if !$queued && $args !~ m{(?:^|\s)(?:--(?:filter|group|list-\S+|version|help)\b|\S*tests/\w)};
        }
    }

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
        # Then the review recorded in this checkout: the gate above only sees that a report is published.
        my ($sha) = "@args" =~ /--match-head-commit[\s=]+([0-9a-f]{40})\b/;
        system("$ENV{GUARD_HOOKS}/ux-review-gate.sh", '--check-merge', $sha // '', $cwd);
        deny("ux-review-gate.sh doesn't run ($!): check that it exists and is executable.") if $? == -1;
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

    next unless $seg =~ /^git\b(.*?)\b(commit|push)\b(.*)$/s;
    my ($opts, $verb, $args) = ($1, $2, $3);
    deny("-c core.hooksPath skips the git hooks. Fix what they report.")
        if $opts =~ /-c\s*\S*hookspath/i;
    deny("--no-verify skips the git hooks. Fix what they report.")
        if $args =~ /(?:^|\s)--no-verify\b/ || ($verb eq 'commit' && $args =~ /(?:^|\s)-n(?:\s|$)/);
}
deny("a merge goes through gh pr merge and its merge gate: run it at the head of a command, not in a string, a subshell or another tool "
     . "(a commit message that quotes it is written in a heredoc).", $rule)
    if $merge_anywhere > $merge_seen;
exit 0
PERL
