# Generation benchmark

`scripts/benchmark.py` measures how long `liaison:generate` takes on a large app, and checks that a second run changes no files. Run it before a release or after a change to the generator.

It copies the example app to a temporary directory in `.amp/in/`. It adds 100 controllers with 500 routes, 200 DTOs, and 1,000 translation keys in each of five languages. It doesn't change tracked files.

## Run it

You need linux, python 3, git, PHP and composer.

1. Install the dependencies with `pnpm run setup`.
2. Add `/.amp/in/` as a line to the file that `git rev-parse --git-path info/exclude` prints. The script refuses to run without it.
3. From the repository root, try a short run:

   ```sh
   python3 -B scripts/benchmark.py --smoke
   ```

4. For a release, use an idle machine and run the full sample. Don't edit sources while it runs:

   ```sh
   python3 -B scripts/benchmark.py --enforce-gates
   ```

`python3 scripts/benchmark.py --help` lists the other options.

## Read the result

The script prints a report and saves it with the logs in `.amp/in/artifacts/benchmark-*/`. Each phase has a limit for its 95th percentile (p95):

| Phase | What it measures | Full runs | Smoke runs | p95 limit |
| --- | --- | ---: | ---: | ---: |
| `cold` | Generation without a cache or earlier output | 5 | 1 | 5 s |
| `noop` | Generation again, with nothing changed | 30 | 2 | 1 s |
| `edit` | Generation after a DTO property is renamed | 30 | 2 | 1 s |

Two more limits apply. Memory must stay at or below 768 MiB, and a `noop` run must not write to `frontend/generated/`. The line that starts with `Gates:` lists every limit that was missed.

The script exits with 1 if the setup, the generation or the check of its output failed. It exits with 2 if it refused to start, or if a limit was missed and you used `--enforce-gates`.

A smoke run has too few samples to judge a release. The times don't include vite, the type check or the browser.

## Compare two versions

1. Check out the old version, run `pnpm run setup` and the full benchmark, and note the report directory.
2. Check out the new version and run `pnpm run setup` again.
3. On the same machine, run the benchmark with the same options and the old report:

   ```sh
   python3 -B scripts/benchmark.py --enforce-gates \
     --baseline .amp/in/artifacts/benchmark-EXAMPLE/report.json
   ```

The run misses a limit if the p95 or the peak memory of a phase grew by more than 20%. For smaller changes, read `regressions_percent` in the new `report.json`, and repeat both runs before you trust it.
