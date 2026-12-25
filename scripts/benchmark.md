# Disposable generation benchmark

Requirements: Linux with `/proc` and inotify, Python 3.10+, Git, PHP and Composer,
and already-installed `fixtures/app/vendor` dependencies. No network install is
performed. Add `/.amp/in/` to the repository-local exclude file reported by
`git rev-parse --git-path info/exclude` if it is not already present.

From the repository root:

```sh
# Full workload, short smoke: 1 cold, 2 warm no-op, 2 warm edited runs.
python3 -B scripts/benchmark.py --smoke

# Release-sized sample: 5 cold, 30 warm no-op, 30 warm edited runs.
python3 -B scripts/benchmark.py --enforce-gates

# Compare with a previous JSON report from the same pinned/idle runner.
python3 -B scripts/benchmark.py --enforce-gates \
  --baseline .amp/in/artifacts/benchmark-EXAMPLE/report.json
```

The default command is `php bin/console --env=dev --no-interaction --no-ansi
liaison:generate`, including its staged UX translation exports. Do not separately
run `ux:translator:warm-cache` when evaluating the integrated write-preserving
generator: UX itself unconditionally rewrites its destination. To compare against
the pre-integration generator, use `--command 'php bin/console
ux:translator:warm-cache && php bin/console liaison:generate'`. The exact command
is recorded in every report. An override is trusted shell code executed in the
disposable application, not in the original fixture.

`--php /path/to/php`, `--composer /path/to/composer`, `--sample-ms 5`,
`--timeout 180` (per run), and `--keep-fixture` are available. An override must
select its own PHP binary if necessary. Exit statuses are 0 for a completed
measurement, 1 for setup/generation/output-verification failure, and 2 for unmet
gates when `--enforce-gates` is supplied. Without that flag, unmet gates still
appear prominently in the report. Smoke never qualifies release performance.

## Isolation and workload

Each invocation copies the fixture's config, source, console entrypoint,
templates, translations and Vue pages into a unique ignored
`.amp/in/benchmark-work-*` application. It copies Composer metadata and bin
proxies, symlinks dependency package directories, and regenerates only the
private autoloader (`composer dump-autoload --no-scripts --no-plugins`). PHPStan's
package is copied too: its subprocesses resolve the application autoloader from
its real vendor path, so a symlink there would break isolation. Liaison
source is loaded from this working checkout. Existing `.env` files, generated
output, `var/`, public assets and development databases are not copied.

The copied project gets its own Symfony cache, logs, sessions, temporary files,
Composer/XDG caches and SQLite paths. Inherited application/database/Composer
environment variables are removed. This is isolation of normal application
writes, not an OS sandbox: dependencies and overrides must be trusted not to
write through package symlinks or absolute paths. Never edit sources or update
dependencies during a release measurement. A source fingerprint change during
the run is reported as a gate failure.

On top of the original fixture, the script adds:

- 100 controllers, each with five exposed GET routes (500 new routes).
- 200 DTOs in the configured frontend DTO root, referenced by synthetic page
  render calls so page inference also has representative work.
- Five locales (`en`, `fr`, `de`, `es`, `nl`), each with 1,000 extra public
  `ui.benchmark.*` messages containing a `%name%` parameter.

Every run verifies 100 controller modules, 500 endpoint modules, 200 DTO modules,
all 5,000 exported locale/key pairs, and the current edited DTO property. The
checks currently target the repository's `frontend/generated/App/...` module
layout; an intentional output-layout change needs a corresponding check update.

## Measurements and gates

Cold runs clear the disposable app's entire `var/`, generated output, TMPDIR and
XDG cache before each sample. OS page cache and shared vendor caches are not
dropped. The last cold run primes the warm sequence; no extra untimed warmup is
hidden. Each edited run renames one DTO property to a unique revision and checks
that revision in generated TypeScript. The edit itself and post-run correctness
checks are outside the timer. This is CLI edit-to-output cost, **not** watcher or
browser latency, and does not cover route/config/catalog edits.

Wall time includes shell/PHP startup and all pipeline subprocesses. Linux
`/proc/*/stat` is sampled every 10 ms plus collection overhead; peak RSS is the
maximum observed sum of resident pages in the command's process group, including
concurrent child processes such as PHPStan workers. Shared pages may be counted
twice; brief peaks or children escaping the group may be missed. Sampling and
completion detection add overhead, especially to very short runs.

Page inference keeps no result cache, so a no-op run analyses the same files as
an edited run and shares its limit. PHPStan starts parallel workers for this
workload; the RSS limit covers their sum.

Reports use nearest-rank p50/p95. The p95 of five cold samples is the maximum.
Gates are p95 cold ≤5 s, no-op ≤1 s, edited ≤1 s, sampled peak RSS ≤768 MiB,
and zero no-op mutations of the generated tree. No-op detection combines
recursive Linux inotify mutation events (including temporary files and same-byte
writes) with byte hashes, size, nanosecond mtime/ctime and inode snapshots.
Events are mutation events, **not an exact syscall or HMR reload count**. Inotify
overflow fails the zero-write gate rather than silently declaring success.
Ordinary cache/log writes outside generated output are permitted.

`--baseline` compares each phase's p95 and maximum RSS and flags regressions
greater than 20%. Matching workload and smoke/full mode are required. Use the
same runner, PHP/INI, dependency versions and command; the script does not make
the machine idle, pin CPUs or perform statistical significance analysis.

Each run keeps JSON/Markdown reports, setup output and per-sample command logs
under a unique `.amp/in/artifacts/benchmark-*` directory. JSON includes raw
samples, mutation examples, changed files, command, Git state, source/lockfile/
installed-dependency fingerprints, CPU/platform and PHP/INI/Composer versions.
The disposable fixture is removed even on failure unless `--keep-fixture` was
requested. No shared tracked app files or development databases are changed.

Not measured: browser HMR, eager locale loading, Valibot/runtime inclusion,
bundle transfer sizes, frontend typecheck/editor costs, 10k-key scaling, SSR,
or application journeys. Those remain separate release evidence from the plan.
