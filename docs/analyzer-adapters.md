# Analyzer Adapters

## Purpose

Every tool in the matrix answers the same question — *what do you report on this
file?* — but no two answer it the same way. They differ in how they are invoked,
what they print, which exit code means "found something", how they say which
version they are, and whether they can be told which PHP version to read the
file as.

This document records what each adapter does and why, so that:

- a reader of the report can tell an analyzer's verdict from a harness artifact,
- a contributor adding a tool knows the shape to fill in,
- a tool author can see what this suite (and, by extension, any tool that drives
  analyzers programmatically) needs from a CLI.

Adapters live in [`conformance/src/Checker/`](../conformance/src/Checker/). Every
claim below is drawn from that code; when the two disagree, the code is right.

For a tool-by-tool comparison of the raw interfaces themselves — independent of
how this repository's adapters cope with them — see
[`analyzer-cli-interfaces.md`](analyzer-cli-interfaces.md).

For dump/trace/assert helpers (`PHPStan\dumpType`, `@psalm-trace`,
`Mago\inspect`, mir MIR0221, and so on) — including how function-style and
trace-style outputs differ — see [`debug-features.md`](debug-features.md).

## The adapter contract

```php
interface Checker
{
    public function name(): string;
    public function version(): string;

    /** @return array<int, list<string>> */
    public function analyse(TestCase $testCase): array;
}
```

`analyse()` returns diagnostics keyed by **1-based line number**, each formatted
as `message [code]` (or just `message` when the tool emits no code). Three rules
apply to every adapter:

1. **Only the primary test file counts.** A test case may carry support files
   (`conformance/fixtures/`, `_`-prefixed companions); they are passed to the
   tool so cross-file symbols resolve, and every diagnostic that does not land in
   the primary file is dropped.
2. **Lines are normalized to 1-based.** LSP servers report 0-based lines; the
   adapter adds one. (Mago's `--reporting-format json` already reports 1-based
   lines.)
3. **Noise that is not a type verdict is dropped explicitly**, by code where the
   tool provides one, and never silently — each exclusion is justified in the
   adapter's docblock.

The harness does not ask a tool to be correct, only to be legible. A tool that
stays silent is recorded as silent.

## Reporting a version

The report prints each tool's version verbatim, so the adapter's job is to get a
single meaningful line out of the tool and stop there.

| Tool | How it is asked | What comes back | Normalization |
| --- | --- | --- | --- |
| PHPStan | `--version` | `PHPStan - PHP Static Analysis Tool 2.2.6` | none |
| Psalm | `--version` | `Psalm 6.16.1@f1f5de59…` | none |
| Phan | `--version` | three lines: Phan, php-ast, host PHP | drops a `php-ast is not installed` line |
| Mago | `--version` | `mago 1.45.0` | none |
| mir | `--version` | `mir 0.62.0` | ANSI escapes stripped |
| Pun | `--version` | `pun 0.4.1` | none |
| NoVerify | `version` (subcommand) | one long line with build date, OS and commit | none |
| Steins | `version` (subcommand) | four-line banner | takes the `steins …` line, strips the trailing ` - <url>` |
| phpy | `--version` | bare `0.2.0` | prefixed with `phpy ` |
| Intelephense | *(nothing)* | — | read from `node_modules/intelephense/package.json` |
| pzoom | *(nothing)* | — | pinned to the announced release in the adapter |
| Phpactor | `--version` | `Phpactor 2026.07.22.0` | none |

Two of these are worth naming as anti-patterns for tool authors. A CLI that
answers only to a `version` **subcommand** breaks every caller that reaches for
`--version` first, and a tool with **no version output at all** forces its
version to be hard-coded by hand — which then goes stale silently, because
nothing in the pipeline can detect the drift.

Steins additionally accepts any unknown flag without complaint, so `--version`
"succeeds" while printing nothing. Silently ignoring unknown flags makes a CLI
untestable from the outside: the caller cannot distinguish *supported and
applied* from *not supported*.

## Stating the PHP version

The corpus uses PHP 8.4+ syntax, so a tool reading it as an older version reports
parse noise instead of the type verdict under test. Every knob that exists is set
to 8.6 (or to the highest version the tool accepts when it cannot reach 8.6) —
see [the README](../README.md) for the policy and
[AGENTS.md](../AGENTS.md) for the maintenance rules.

| Tool | Knob | Where it is set |
| --- | --- | --- |
| PHPStan | `phpVersion: 80600` | `conformance/phpstan.dist.neon`, `conformance/phpstan-no-strict.neon` |
| Psalm 7 (`psalm-next`) | `phpVersion="8.6"` | `conformance/psalm-next.xml` |
| Psalm 6 | `phpVersion="8.5"` | `conformance/psalm.xml` (Psalm 6 maxes out at 8.5) |
| pzoom | same attribute | reads Psalm's config |
| Phan | `--target-php-version 8.5` | `PhanChecker` (highest explicit target Phan accepts) |
| Mago | `--php-version 8.6` | `MagoChecker` (global flag, before `analyze`) |
| mir | `--php-version 8.6` | `MirChecker` |
| Pun | `[php] version = "8.6"` | `conformance/pun.toml` |
| Intelephense | `environment.phpVersion` (`8.6.0`) | `intelephense-client.mjs`, over LSP |
| NoVerify | — | only `--php7`, a boolean |
| phpy | — | no option |
| Steins | — | no option (and unknown flags are ignored) |
| Phpactor | — | no option |

Psalm deserves a warning of its own. With no `phpVersion` in the config it infers
one from `require.php` in the nearest `composer.json`, walking a candidate list
from 5.4 upward and taking the **lowest** version the constraint admits — so
`">=8.2"` means *analyse as 8.2*, not *as at least 8.2*. That is why the suite
states the version in `psalm.xml` and keeps the corpus version out of
`require.php` entirely.

## Per-adapter notes

### PHPStan — two columns, one binary

`phpstan` and `phpstan-strict` are the same executable under different configs:
the plain column uses `phpstan-no-strict.neon`, the strict column
`phpstan.dist.neon` with `strictRules.allRules: true`. Both run at `--level=max`
with `--error-format=raw`, which prints `<path>:<line>:<message>`.

Only the plain column resolves levels. Because PHPStan's levels enable rule sets
rather than inference tiers, each diagnostic is tagged with the lowest level that
reports it (`[reported-from-level=N]`). Resolving that per test would cost ~585
invocations, so the ladder is walked **once for the whole corpus** — ten runs,
indexed by file and message — while the authoritative pass stays per test. A
message the shared index has never seen (project-wide rules mean something
different when the project is one file) falls back to a per-test walk.

Exit codes 0 and 1 are both normal.

PHPStan prints `[identifier=argument.type]` after each message in the raw
format when it believes an AI agent is driving it (`PHPStan\Internal\AgentDetector`,
which reads `AI_AGENT`, `CLAUDECODE`, `CODEX_THREAD_ID` and friends). That is a
property of the shell the suite was started from, not of the analyzer, so the
adapter unsets those variables before every invocation. Without that, a run
started from an agent harness stores a different message format from the one
CI produces, and the diff reads as a version change that never happened.

### Psalm — JSON, and a config that answers back

`--output-format=json` with `--config`; issues are matched on `file_path` and
keyed by `line_from`, formatted as `message [IssueType]`. Exit code 2 means
issues were found and is treated as success.

### psalm-next — the 7.x line, folded into the psalm column

A second Psalm installation (`vendor-bin/psalm-next`, currently
`7.27.0`) run through the same adapter with a config of its own
(`conformance/psalm-next.xml` — a copy of `psalm.xml` plus the 7.x-only
purity and taint suppresses, which Psalm 6's schema rejects). It is a configuration
of the psalm column's metadata: the reference and release tables describe
Psalm once. The index matrix does not give 7.x a column of its own: the
column is 6.x, the header names 7.x on a second line (`6.21.4` /
`7.27.0`), cells tag `(7 Pass)` / `(7≠)` where the two diverge, and the
detail pages show a `psalm 7` row. Only the CLI is measured — no LSP probe
for the 7.x line. The 7.x-only purity findings
(`MissingPureAnnotation`, `MissingAbstractPureAnnotation`) are suppressed
in `psalm-next.xml`; and the version banner reads `Psalm 7.27.0@…`,
which the version pattern still parses with a prerelease suffix so a
future `7.0.0-rcN` would link to the tag that exists.

### pzoom — a Psalm port folded into Psalm's column

pzoom reads the same `psalm.xml` and aims at Psalm 6 compatibility, so the report
merges it into the `psalm` column and surfaces it only where the two diverge. Its
`--format json` is not wired up, so the adapter parses console lines of the form
`ERROR: <IssueType> - <path>:<line>:<col> - <message> (see <url>)`, dropping the
trailing link. Paths come back relative, so matching is by basename. The binary
is located by `PZOOM_BIN` when set.

### Phan — a directory plus the files

Phan is invoked with `--directory conformance/tests` *and* the test's own paths,
in `--output-mode text` (`<path>:<line> <IssueType> <message>`), with
`--allow-polyfill-parser` so it runs without the `php-ast` extension. Output is
filtered by absolute-path prefix.

### Mago — workspace-relative paths, chatty stream

Mago takes a `--workspace` (here `conformance/`) and rejects paths outside it, so
the adapter converts absolute paths to workspace-relative and raises if a path
escapes. `--colors never` is required: Mago colorizes regardless of TTY.

The JSON report is not alone on the stream — since 1.45 Mago prints `INFO` lines
both before it (`Overriding workspace directory with …`) and after it (`No issues
found.`). The payload is therefore cut from the first `{` to the last `}` rather
than taken from the first brace to the end, and a run with no JSON at all but a
`No issues found.` line is read as empty. Each issue's annotations are searched
for the one of kind `Primary`, whose `span.start.line` is 0-based.

### mir — the two-path trick

Given a single input path, mir walks up to find a Composer root and hard-exits
with code 2 when that `composer.json` has no `autoload` section — which is the
case here. Passing two or more paths puts mir in its plain flow (bundled stubs,
no Composer discovery), so the adapter always prepends a neutral empty anchor
file and filters the anchor's diagnostics back out. Output is
`<file>:<line>:<col> <severity>[<code>] <name>: <message>`, with ANSI escapes
stripped from both the analysis and the version output.

### NoVerify — JSON hidden in a stream

`check --output-json --full-analysis-files <files> <target>`; the JSON document
is found as the first line beginning with `{`. Reports are matched on `filename`
and formatted as `message [check_name]`. Exit code 2 means issues were found.

### PHPantom — the analyze CLI, one file at a time

The `analyze` subcommand of the same binary the LSP probes launch
(`phpantom_lsp analyze --format json --no-colour --project-root conformance
<file>`), so the CLI and LSP columns measure one engine two ways. It takes
exactly one path, which is fine for this corpus: no test loads fixture
support files. Exit code 1 means findings were made and is treated as
success (Psalm's exit-2 rule); syntax errors arrive as ordinary
`syntax_error` diagnostics rather than on a separate channel. The JSON keys
files by the path as given, so the adapter passes the absolute test path
and matches by basename. No PHP version knob is set: the Mago parser
accepts the corpus's 8.4/8.5 syntax regardless of `php.version`, like the
tools that expose nothing to set.

`--project-root` pins the root to `conformance/` rather than the current
directory, because that is where PHPantom reads `.phpantom.toml`. The copy
there turns on the diagnostics PHPantom leaves off by default
(`unresolved-member-access`, `extra-arguments`, `magic-properties`,
`partial-union-members`, `possibly-empty-mismatches`),
since every other column runs at its strictest setting. The LSP probes copy
the same file into each PHPantom workspace.

### Pun — `pun.toml`, per-test isolation, agent detector off

`pun analyse --no-agent --config conformance/pun.toml --format=json <paths...>`
runs from `conformance/` (Pun resolves its root from `cwd`). `conformance/pun.toml`
pins `[php] version = "8.5"`, `[analyse] preset = "max"`, and
`bleeding-edge = true`. Five `max`-preset rules are turned off in `pun.toml` as
fixture noise: `types/missing-throws`, `types/missing-method-throws`, and
`types/missing-hook-throws` (which fire `missingType.checkedException` on
`random_int()` and assertion helpers and mask `throws.void` in
`phpdoc_advanced_phpstan_throws_void`, the same rationale `MirChecker` uses for
dropping `MIR1102`), plus `dead-code/unused-function-parameter` and
`dead-code/unused-method-parameter` (the same rationale as `P1003` and
`MIR0501`).

Invocations run per test case (`[...supportPaths, testPath]`) rather than over
the whole `tests/` directory: in Pun, if any file in an invocation hits a
`phpstan.parse` error, `pun analyse` discards all non-parse errors across the
entire batch. Both `PUN_AGENT=0` and `--no-agent` are passed so Pun's agent
detector never alters CLI behaviour. Exit codes 0 (clean) and 1 (findings
reported) are treated as success; exit 2 is a run/config failure. `PUN_BIN`
overrides the binary path when set.

### Intelephense — a language server, not a CLI

Intelephense ships no CLI, so the suite drives the server over stdio with a
minimal LSP client, [`intelephense-client.mjs`](../conformance/src/Checker/intelephense-client.mjs):

1. copy the test's files into a private temp workspace — the server indexes its
   root, so pointing it at `conformance/tests` would pull in the whole corpus;
2. `initialize` with a scratch `storagePath` and `clearCache`;
3. push settings via `workspace/didChangeConfiguration`, **and** answer
   `workspace/configuration` requests with the same object — a server may ask
   rather than accept a push, and a setting only honoured on one of the two paths
   is a setting that silently does not apply;
4. `didOpen` every file and collect `publishDiagnostics`;
5. finish after a 1.5 s quiet period following the target's diagnostics, capped
   at 45 s — a push-based protocol never says "that is all I have to say".

Diagnostics are 0-based and get `+1`. `P1003` ("symbol is declared but not used")
is dropped: these fixtures exist to exercise a signature, not to consume every
parameter.

### phpy — private workspace, message-text filtering

phpy (DEVSENSE's PHP Tools engine as a Node CLI) indexes everything under its
root, defaulting to the working directory, so each test runs in a private temp
workspace with that workspace as cwd. Output lines are
`file://<path>(<line>, <col>): <message>`; phpy resolves symlinks in the paths it
prints, so matching is by basename.

phpy attaches no code to its diagnostics, which leaves message-text matching as
the only way to drop noise. Two patterns are excluded, both verified against
every recorded result before being added rather than guessed: the
unused-assignment notice, and the "call in global namespace" performance hint.
A tool that emits stable diagnostic identifiers spares its consumers this.

### Steins — a proof layer, run wide on purpose

Steins reports only provable runtime breakage, so silence from it is an honest
verdict rather than a miss. The adapter runs `check --profile contracts` because
the default profile is deliberately proof-layer-only, which would hide the
contract-layer findings many cases assert on. `--format json` yields
`findings[]` with `path`, `line` and `id`.

`vendor/bin/steins` is a PHP launcher that downloads the platform binary on first
use and reports progress on stderr, so stderr is dropped everywhere in this
adapter — it must never reach the parsed output. `STEINS_BIN` points the suite at
a local build.

### Phpactor — JSON that used to speak in bytes

`worse:analyse --format=json` pays a fixed Worse Reflection bootstrap cost per
invocation, so `PhpactorChecker` runs the corpus once, the same reasoning
`PhpStanChecker` applies to its level ladder. The output is one JSON object per
line rather than a JSON array. Progress shared that stream until 2026.06.23.0,
which moved it to STDERR; anything that does not decode to an object is still
skipped.

Until that release the position was `range.start`, a **byte offset into the
file**. Worse Reflection works in `ByteOffset` from parse to diagnostic and
the formatter printed it raw, so the adapter was the only one in the suite
that had to read the source back to learn which line a diagnostic landed on.
2026.06.23.0 added `line`, `col`, `code`, and a readable `severity` string
(`severity` had been `{}`). The adapter prefers `line` and still falls back
to counting newlines up to the offset — a parser that assumed a `line` field
on the older format got `0` from every diagnostic and recorded a silent
tool, which looks exactly like a clean run.

Paths come back relative to the *invoking* working directory rather than to
`--working-dir`, so matching is by basename — the same accommodation
`PzoomChecker` already makes for a tool that does not control its own path
formatting. Exit codes 0 (clean) and 1 (issues found) are both normal.

### Qodana — PhpStorm run headless, SARIF as fallback

Qodana is proprietary and cannot be shipped here, so the column is measured
through a PhpStorm installation someone holds a licence for. The default path
is headless: `PhpStormLauncher` finds the IDE binary (Home then
`/Applications`, `PHPSTORM` overrides) and `QodanaChecker` runs PhpStorm's
[command-line inspector](https://www.jetbrains.com/help/phpstorm/command-line-code-inspector.html);
`PhpStormInspectionReport` reads the JSON. Particulars are at the end of this
section. A full matrix run includes this column; `--tool=qodana` and
`make run-qodana` measure it alone.

The inspector does not start while another PhpStorm instance is running. The
runner then skips the column (an explicit `--tool=qodana` exits 1) rather than
failing every other analyzer.

`--tool=qodana` with no launcher still accepts a leftover `qodana.sarif.json`
from the IDE's
[Run Qodana in the IDE](https://www.jetbrains.com/help/qodana/quick-start.html#quickstart-run-in-ide)
action; `QodanaSarifReport` normalises it. That is the fallback, not the
default.

This is deliberately not [qodana-cli](https://github.com/JetBrains/qodana-cli),
which is a separate artifact with its own versioning and its own Qodana Cloud
licensing. The `linter:` field in `qodana.yaml` pins a version of that CI
container, and nothing here ever runs it.

Everything else follows from having no binary to invoke. The configuration is
pinned instead, and it takes two files that do not compose the way one would
guess: the effective inspection set is `(qodana.yaml profile + include)`
intersected with `.idea/inspectionProfiles/Project_Default.xml`. The named
profile sets the ceiling and is the only place an inspection can be added; the
project profile can only subtract. Marking something `enabled="true"` there
does nothing if `qodana.starter` does not carry it.

Four things about the report itself are worth knowing. `tool.driver.rules` is
empty — rule metadata lives in `tool.extensions[].rules`, split across 48
plugins. Everything in the file is localised, taxonomy included, so
inspections are selected by an explicit list of ASCII ids rather than by
taxon. `runs[0].properties["qodana.promo.results"]` is a rotating sample of
what the profile leaves disabled, not a result set, and is ignored. And the
sibling `qodana-short.sarif.json` carries the same summary counts over an
empty `results` array, so reading it would record a clean run.

Report selection is by modification time: PhpStorm numbers runs
`qodana_output`, `qodana_output1`, … and wipes the set on restart, so the
counter resets and the unsuffixed directory becomes newest again.

The property every other adapter gets for free is that its results describe
the corpus as it is now. Here they describe the corpus as it was when someone
last ran the inspection, and SARIF carries no list of what was analysed — so
silence about a file cannot be read as a clean result. A test written since
the report was produced would otherwise join the matrix already green.

`QodanaChecker` therefore implements `CoverageAware`, and a test whose file
or support file is newer than the report's `startTimeUtc` is recorded as
`Not measured` rather than as a pass, with a note naming the file and the
report it outran. The matrix gives that its own hatched cell, so adding a
test case shows immediately which column still owes an answer.

Modification time, not git history: the report snapshots a working tree, not
a commit, so a test added but not yet committed is absent from every revision
and was nonetheless inspected. Keying on the revision would mark such a test
unmeasured permanently, including right after someone re-ran the inspection.
The mtime failure mode is one-directional — a fresh clone or a branch switch
asks for an inspection that was not strictly needed, and never claims a
measurement that was not taken.

PhpStorm anchors PHPDoc diagnostics to the `@param` or `@return` line rather
than the declaration below it, which the corpus already accommodates:
`ExpectationParser::docblockAbove()` extends each `// T` marker over the
docblock above it, so an "undefined class `non-empty-string`" on the tag line
records as unrecognized rather than as a false positive.

The headless route, `phpstorm inspect <project> <profile> <output> -format
json -d conformance/tests`, has particulars of its own:

- It writes one `<InspectionId>.json` per inspection, each a `problems` list,
  plus `.descriptions.json`, which records the profile and every inspection's
  plugin, build and enabled state. The pinned project profile is passed
  explicitly, so the effective set is that profile alone rather than its
  intersection with `qodana.yaml`; every `TYPE_RULES` inspection is enabled
  there, and the reader refuses output in which one is not, since it would
  read as a clean result. Messages match the SARIF ones byte for byte.
- It is PhpStorm itself, so an ordinary PhpStorm licence runs it. The
  `qodana` app starter in the same installation does not: it relaunches the
  IDE as "Qodana for PHP" (`QDPHP-<build>`) and exits with "No valid license
  found".
- It does not start while another PhpStorm instance is running. The runner
  skips the column in that case; `--tool=qodana` exits 1 instead of skipping.
- Before inspecting, PhpStorm's PHP project configurator runs
  `composer install` for any composer.json whose vendor directory is
  missing. At this repository's root the bin plugin forwards that install into
  every vendor-bin namespace, and drops `{}` composer.json/composer.lock stubs
  into the npm-installed ones. The checker therefore refuses to start until
  the root `vendor/` exists.
- The output records no time, so the checker records when it launched the
  inspector, and coverage is judged against that.
- The version banner reads `PhpStorm <build>` instead of `Qodana <build>`:
  the same build number, naming what actually ran.

Measured against PhpStorm 2026.3 (263.7307.215). Versus the 2026.2.4
(262.11879.104) column, every Pass/Fail cell stayed.
`generics_array_iterator_constructor_inference` remains Fail: 2026.3
reports `PhpStrictTypeCheckingInspection` on the valid-control
`$iterator->current()` lines as well as the expected mismatches. The four
`debug_*` rows that call PHPStan's and Mago's debug functions dropped
leftover "Undefined namespace" lines — this run's IDE resolved those
namespaces from `vendor-bin/`. Which namespaces resolve depends on what
the IDE indexes.

The `Falls back to …` statuses in this column were curated against PhpStorm
2026.2.3, from PhpStorm's own account rather than from the corpus probes
alone. 2026.2.4 and 2026.3 moved no verdicts on those rows. Each spelling was declared
on a PHPDoc-only parameter and called with the same set of values as a
parameter of its candidate base type, through the headless MCP server
(`get_file_problems`, see `docs/language-servers.md`).
There the parameter inspection names the type it checks against — "Expected
parameter of type 'int', 'string' provided" — and a spelling counts as widened
only when it is checked under the base type's name and rejects exactly what
the base type rejects. For returns, Quick Documentation of the call's result
gave the inferred type. Spellings PhpStorm models exactly (`scalar`,
`array-key`, `true`, `false`) are left as partly enforced, with notes on the
two leniencies behind their misses: `null` passes a PHPDoc type containing
`string`, and a union passes wherever one of its members fits. A new PhpStorm
build can change any of this, so the curation needs re-checking when the
column is re-measured on one.

### SonarQube — evaluated, not a report column

Not a matrix or reference-table column. The evaluation is [#10](https://github.com/zonuexe/php-typing-conformance/issues/10); `--tool=sonarqube` remains so the scan can be repeated.

sonar-scanner cannot analyse offline. It downloads the bundled sonar-php
plugin and the "Sonar way" profile from a SonarQube server, uploads a
report, and the issues exist only on that server afterwards. This suite
talks to a local Community Build (`SONAR_HOST_URL`, default
`http://127.0.0.1:9000`) with `SONAR_TOKEN`. When either is missing the
checker is omitted from the run, so committed results are not overwritten
with empty passes.

One corpus scan per process, sliced by basename. The tests sit under a
directory named `tests/`, which makes the text/secrets sensor skip them
as test files; the PHP sensor still runs, and that is the one we read.

sonar-php is a rule catalogue, not a PHPDoc type checker. A scan of this
corpus produced no argument-type or return-type findings. The empty-function
(`php:S1186`) and unused-parameter (`php:S1172`) rules fire on every typed
sink stub, so they are dropped — they are the fixture shape. `rand()` /
generic-`Exception` / PSR-2 modifier-order findings are dropped for the
same reason. Silence on a `// T` row is the measurement.

There is no PHP-version knob. sonar-php 3.59 documents support through 8.4.
The version banner is `SonarQube <server> (php <plugin>)`; the plugin
version is what the column measures.

```sh
docker run -d --name sonarqube -p 9000:9000 \
  -e SONAR_ES_BOOTSTRAP_CHECKS_DISABLE=true sonarqube:community
export SONAR_TOKEN=…   # from the server's user-token page
php conformance/src/main.php --tool=sonarqube
```

## What the suite wants from a CLI

Collected from the friction above, in rough order of how much work each one saves
a caller:

- **Machine-readable output** behind a flag, complete on its own stream. If
  progress or informational lines share that stream, the payload has to be cut
  out by brace-matching — which works, but only because someone noticed.
- **A stable identifier per diagnostic.** Without one, filtering noise means
  matching English message text, which breaks on any wording change.
- **Absolute paths, or paths that match what was passed in.** Symlink resolution
  and relative output both force basename matching, which cannot distinguish two
  files of the same name.
- **Documented exit codes**, distinguishing "clean", "found issues" and "failed
  to run". Here 0/1 usually means the first two, but Psalm and NoVerify use 2 for
  "found issues" and mir uses 2 for "could not start".
- **No color unless the output is a terminal**, or a flag to turn it off.
- **Analyse what you were given.** Two tools index their whole working directory
  regardless of the paths on the command line, which is why two adapters build a
  private workspace per test.
- **`--version`**, printing one line, with no subcommand required.
- **A way to state the target PHP version**, and an error — not silence — when a
  flag is not understood.
