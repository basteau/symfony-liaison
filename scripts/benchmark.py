#!/usr/bin/env python3
"""Disposable Linux generation benchmark. See benchmark.md for methodology/limits."""

import argparse
import ctypes
import hashlib
import json
import math
import os
from pathlib import Path
import platform
import shlex
import shutil
import signal
import struct
import subprocess
import sys
import tempfile
import time


ROOT = Path(__file__).resolve().parents[1]
LOCALES = ("en", "fr", "de", "es", "nl")
LIMITS = {"cold": 5.0, "noop": 1.0, "edit": 1.0}


def capture(argv, cwd=ROOT):
    return subprocess.check_output(argv, cwd=cwd, text=True, stderr=subprocess.STDOUT).strip()


def write(path, value):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(value)


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def source_digest():
    result = hashlib.sha256()
    for directory in (ROOT / "liaison", ROOT / "fixtures/app/config", ROOT / "fixtures/app/src"):
        for path in sorted(directory.rglob("*")):
            if path.is_file():
                result.update(str(path.relative_to(ROOT)).encode())
                result.update(path.read_bytes())
    return result.hexdigest()


def dto_source(revision):
    return fr"""<?php
declare(strict_types=1);
namespace App\Dto\Frontend\Benchmark;
final readonly class Dto000 {{
    public function __construct(public string $id, public string $revision{revision:04d}) {{}}
}}
"""


def prepare_fixture(work, php, composer):
    """Copy application inputs; share only dependency code, never Composer metadata."""
    app = work / "app"
    source = ROOT / "fixtures/app"
    app.mkdir()
    for directory in ("bin", "config", "src", "templates", "translations"):
        shutil.copytree(source / directory, app / directory)
    # Generated Symfony reference files are not configuration inputs.
    (app / "config/reference.php").unlink(missing_ok=True)
    shutil.copytree(source / "frontend/pages", app / "frontend/pages")
    shutil.copy2(source / "composer.lock", app / "composer.lock")
    manifest = json.loads((source / "composer.json").read_text())
    manifest["autoload"]["psr-4"]["Basteau\\Liaison\\"] = str(ROOT / "liaison/src") + "/"
    manifest.pop("autoload-dev", None)
    manifest.setdefault("config", {})["autoloader-suffix"] = "LiaisonBenchmark"
    write(app / "composer.json", json.dumps(manifest, indent=2) + "\n")
    vendor = app / "vendor"
    vendor.mkdir()
    for path in (source / "vendor").iterdir():
        if path.name in ("composer", "phpstan"):
            # PHPStan resolves its host vendor root from its own real path. Sharing
            # its package would load the original fixture autoloader in subprocesses.
            shutil.copytree(path, vendor / path.name)
        elif path.name == "autoload.php":
            shutil.copy2(path, vendor / path.name)
        elif path.name == "bin":
            # Composer may regenerate proxies: these must not point at shared writable files.
            shutil.copytree(path, vendor / path.name, symlinks=False)
        else:
            (vendor / path.name).symlink_to(path.resolve(), target_is_directory=path.is_dir())
    env = os.environ.copy()
    # Do not inherit a host application's DB/cache/Composer settings.
    for name in list(env):
        if name.startswith(("APP_", "DATABASE_", "DOCTRINE_", "COMPOSER", "SYMFONY_", "LIAISON_")):
            env.pop(name)
    env.update(APP_ENV="dev", APP_DEBUG="1", LIAISON_SSR="0", COMPOSER_NO_INTERACTION="1",
               DATABASE_URL="sqlite:///" + str(app / "var/benchmark.sqlite"),
               TMPDIR=str(work / "tmp"), COMPOSER_HOME=str(work / "composer-home"),
               COMPOSER_CACHE_DIR=str(work / "composer-cache"), XDG_CACHE_HOME=str(work / "xdg-cache"))
    (work / "tmp").mkdir()
    with (work / "composer.log").open("w") as log:
        subprocess.run([composer, "dump-autoload", "--no-scripts", "--no-plugins", "--no-interaction"],
                       cwd=app, env=env, stdout=log, stderr=subprocess.STDOUT, check=True)
    # A fresh project root makes Symfony's cache, logs, sessions and Projects SQLite local.
    (app / "var").mkdir(exist_ok=True)
    with (app / "config/routes.yaml").open("a") as output:
        output.write("\nbenchmark:\n  resource: ../src/Controller/Benchmark/\n"
                     "  type: attribute\n  defaults: { _liaison: true }\n")
    write(app / "config/packages/zz_benchmark.yaml",
          "framework:\n  enabled_locales: [en, fr, de, es, nl]\n"
          "  session:\n    save_path: '%kernel.project_dir%/var/sessions'\n")
    for index in range(200):
        text = dto_source(0) if index == 0 else fr"""<?php
declare(strict_types=1);
namespace App\Dto\Frontend\Benchmark;
final readonly class Dto{index:03d} {{
    public function __construct(public string $id, public string $label, public ?int $rank = null) {{}}
}}
"""
        write(app / f"src/Dto/Frontend/Benchmark/Dto{index:03d}.php", text)
    for index in range(100):
        methods = []
        for method in range(5):
            dto = (index * 5 + method) % 200
            methods.append(f"""    #[Route('/benchmark/{index}/{method}/{{id}}', name: 'benchmark_{index}_{method}', methods: ['GET'])]
    public function action{method}(string $id, Liaison $liaison): Response
    {{
        return $liaison->render('Benchmark/Show', ['item' => new Dto{dto:03d}($id, 'label')]);
    }}
""")
        imports = "\n".join(f"use App\\Dto\\Frontend\\Benchmark\\Dto{(index * 5 + n) % 200:03d};"
                            for n in range(5))
        write(app / f"src/Controller/Benchmark/Controller{index:03d}.php", fr"""<?php
declare(strict_types=1);
namespace App\Controller\Benchmark;
use Basteau\Liaison\Liaison;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
{imports}
final class Controller{index:03d} {{
{''.join(methods)}}}
""")
    write(app / "frontend/pages/Benchmark/Show.vue", "<template><p>Benchmark</p></template>\n")
    for locale in LOCALES:
        write(app / f"translations/messages.{locale}.php", "<?php\nreturn [\n" + "".join(
            f"    'ui.benchmark.key{key:04d}' => '{locale} message {key} %name%',\n"
            for key in range(1000)) + "];\n")
    # A single process group includes the shell, PHP and inference subprocesses.
    prefix = shlex.quote(php) + " bin/console --env=dev --no-interaction --no-ansi "
    command = prefix + "liaison:generate"
    return app, env, command


def snapshot(directory):
    result = {}
    for path in sorted(directory.rglob("*")):
        if path.is_file():
            stat = path.stat()
            result[str(path.relative_to(directory))] = (
                stat.st_size, stat.st_mtime_ns, stat.st_ctime_ns, stat.st_ino, digest(path))
    return result


class WriteMonitor:
    """Linux inotify records even same-byte writes or replaced-then-restored files."""

    MASK = 0x2 | 0x4 | 0x8 | 0x40 | 0x80 | 0x100 | 0x200 | 0x400 | 0x800

    def __init__(self, root):
        self.libc = ctypes.CDLL(None, use_errno=True)
        self.fd = self.libc.inotify_init1(os.O_NONBLOCK | os.O_CLOEXEC)
        if self.fd < 0:
            raise OSError(ctypes.get_errno(), "inotify_init1")
        self.root = root
        self.watches = {}
        self.count = 0
        self.examples = []
        self.overflow = False
        self.add(root)
        for path in root.rglob("*"):
            if path.is_dir():
                self.add(path)

    def add(self, path):
        descriptor = self.libc.inotify_add_watch(self.fd, os.fsencode(path), self.MASK)
        if descriptor < 0:
            raise OSError(ctypes.get_errno(), f"inotify_add_watch: {path}")
        self.watches[descriptor] = path

    def drain(self):
        while True:
            try:
                data = os.read(self.fd, 1024 * 1024)
            except BlockingIOError:
                return
            offset = 0
            while offset < len(data):
                descriptor, mask, cookie, length = struct.unpack_from("iIII", data, offset)
                name = os.fsdecode(data[offset + 16:offset + 16 + length].split(b"\0", 1)[0])
                offset += 16 + length
                if mask & 0x4000:
                    self.overflow = True
                if not mask & self.MASK:
                    continue
                path = self.watches.get(descriptor, self.root) / name
                self.count += 1
                if len(self.examples) < 10:
                    self.examples.append({"path": str(path.relative_to(self.root)), "mask": hex(mask)})
                if mask & 0x40000000 and mask & (0x100 | 0x80) and path.is_dir():
                    self.add(path)

    def finish(self):
        try:
            self.drain()
            return {"events": self.count, "overflow": self.overflow, "examples": self.examples}
        finally:
            os.close(self.fd)


def group_rss(group):
    total = 0
    processes = 0
    page = os.sysconf("SC_PAGE_SIZE")
    for path in Path("/proc").iterdir():
        if not path.name.isdecimal():
            continue
        try:
            fields = (path / "stat").read_text().rsplit(")", 1)[1].split()
            if int(fields[2]) == group:  # fields begin at stat field 3; pgrp is field 5.
                total += int(fields[21]) * page  # rss is field 24.
                processes += 1
        except (FileNotFoundError, ProcessLookupError, PermissionError):
            pass
    return total, processes


def measure(command, app, env, log_path, interval, timeout, monitor=None):
    peak = samples = max_processes = 0
    with log_path.open("w") as log:
        started = time.perf_counter()
        process = subprocess.Popen(command, shell=True, cwd=app, env=env,
                                   stdout=log, stderr=subprocess.STDOUT, start_new_session=True)
        try:
            while True:
                rss, processes = group_rss(process.pid)
                peak = max(peak, rss)
                max_processes = max(max_processes, processes)
                samples += 1
                if monitor:
                    monitor.drain()
                status = process.poll()
                if status is not None:
                    break
                if time.perf_counter() - started > timeout:
                    raise TimeoutError(f"Generation exceeded {timeout}s; see {log_path}")
                time.sleep(interval)
        except BaseException:
            os.killpg(process.pid, signal.SIGKILL)
            process.wait()
            raise
        seconds = time.perf_counter() - started
    if status:
        raise RuntimeError(f"Generation exited {status}; see {log_path}\n{log_path.read_text()[-4000:]}")
    return {"seconds": seconds, "peak_rss_bytes": peak, "rss_samples": samples,
            "max_observed_processes": max_processes, "log": log_path.name}


def verify_output(output, revision):
    """Check that the timed command actually exported the synthetic workload."""
    dto = output / "App/Dto/Frontend/Benchmark"
    controllers = output / "App/Controller/Benchmark"
    if len(list(dto.glob("Dto*.d.ts"))) != 200 or len(list(controllers.glob("Controller*.js"))) != 100:
        raise RuntimeError("Synthetic DTO/controller output is incomplete")
    endpoints = list(controllers.glob("Controller*/*.js"))
    if len(endpoints) != 500:
        raise RuntimeError(f"Expected 500 synthetic endpoint modules, got {len(endpoints)}")
    for controller in controllers.glob("Controller*.js"):
        exports = controller.read_text().splitlines()
        for method in range(5):
            action = f"action{method}"
            if f"export {{ default as {action} }} from './{controller.stem}/{action}'" not in exports:
                raise RuntimeError(f"Missing static export {controller.stem}.{action}")
    if f"revision{revision:04d}" not in (dto / "Dto000.d.ts").read_text():
        raise RuntimeError("Edited DTO output is stale")
    translations = output / "translations"
    # UX versions have changed dump layout; look in locale-named JS/TS/JSON files.
    for locale in LOCALES:
        files = [p for p in translations.rglob("*") if p.is_file()
                 and locale in p.relative_to(translations).with_suffix("").parts]
        text = "\n".join(path.read_text() for path in files)
        if not all(f"ui.benchmark.key{key:04d}" in text for key in range(1000)):
            raise RuntimeError(f"Missing 1,000 exported translation keys for {locale}")


def percentile(values, fraction):
    return sorted(values)[math.ceil(len(values) * fraction) - 1]


def summarize(runs):
    return {phase: {"runs": len(items),
                    "p50_seconds": percentile([r["seconds"] for r in items], 0.5),
                    "p95_seconds": percentile([r["seconds"] for r in items], 0.95),
                    "max_rss_mib": max(r["peak_rss_bytes"] for r in items) / 1024 ** 2}
            for phase, items in runs.items()}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--smoke", action="store_true", help="1 cold / 2 no-op / 2 edit; same full-size workload")
    parser.add_argument("--php", default=shutil.which("php"))
    parser.add_argument("--composer", default=shutil.which("composer"))
    parser.add_argument("--command", help="Replace pipeline, run by /bin/sh in disposable app (trusted code only)")
    parser.add_argument("--sample-ms", type=float, default=10)
    parser.add_argument("--timeout", type=float, default=120, help="Seconds per generation")
    parser.add_argument("--keep-fixture", action="store_true")
    parser.add_argument("--baseline", type=Path, help="Prior report.json on the same runner; flag >20%% regression")
    parser.add_argument("--enforce-gates", action="store_true", help="Exit 2 for unmet performance/write gates")
    args = parser.parse_args()
    if sys.platform != "linux" or not args.php or not args.composer:
        parser.error("Linux /proc + inotify, PHP and Composer with fixture dependencies are required")
    if args.sample_ms <= 0 or args.timeout <= 0:
        parser.error("sample-ms and timeout must be positive")
    exclude = Path(capture(["git", "rev-parse", "--git-path", "info/exclude"]))
    if not exclude.is_absolute():
        exclude = ROOT / exclude
    if "/.amp/in/" not in exclude.read_text().splitlines():
        parser.error(f"Add /.amp/in/ to {exclude} before running (scratch safety requirement)")
    artifacts = ROOT / ".amp/in/artifacts"
    artifacts.mkdir(parents=True, exist_ok=True)
    report_dir = Path(tempfile.mkdtemp(prefix="benchmark-", dir=artifacts))
    work = Path(tempfile.mkdtemp(prefix="benchmark-work-", dir=ROOT / ".amp/in"))
    print(f"Reports/logs: {report_dir}", flush=True)
    runs = {"cold": [], "noop": [], "edit": []}
    report = {"smoke": args.smoke, "limits": [], "runs": runs}
    try:
        app, env, default_command = prepare_fixture(work, args.php, args.composer)
        command = args.command or default_command
        report.update(command=command, fixture=str(app),
                      workload={"added_controllers": 100, "added_routes": 500, "added_dtos": 200,
                                "locales": LOCALES, "added_exported_keys_per_locale": 1000},
                      environment={"platform": platform.platform(), "cpu": platform.processor(),
                                   "cpu_info": Path("/proc/cpuinfo").read_text().split("\n\n", 1)[0],
                                   "cpu_count": os.cpu_count(), "php": capture([args.php, "-v"]),
                                   "php_ini": capture([args.php, "--ini"]),
                                   "composer": capture([args.composer, "--version"]),
                                   "git_head": capture(["git", "rev-parse", "HEAD"]),
                                   "git_status": capture(["git", "status", "--short"]),
                                   "source_sha256": source_digest(),
                                   "installed_dependencies_sha256": digest(app / "vendor/composer/installed.json"),
                                   "fixture_lock_sha256": digest(ROOT / "fixtures/app/composer.lock"),
                                   "root_lock_sha256": digest(ROOT / "composer.lock")},
                      sample_ms=args.sample_ms)
        output = app / "frontend/generated"
        counts = (1, 2, 2) if args.smoke else (5, 30, 30)
        revision = 0
        for phase, count in zip(runs, counts):
            for number in range(count):
                if phase == "cold":
                    for cache in (app / "var", work / "tmp", work / "xdg-cache"):
                        shutil.rmtree(cache, ignore_errors=True)
                        cache.mkdir()
                    shutil.rmtree(output, ignore_errors=True)
                if phase == "edit":
                    revision += 1
                    write(app / "src/Dto/Frontend/Benchmark/Dto000.php", dto_source(revision))
                before = snapshot(output) if phase == "noop" else None
                monitor = WriteMonitor(output) if phase == "noop" else None
                try:
                    run = measure(command, app, env, report_dir / f"{phase}-{number + 1:02d}.log",
                                  args.sample_ms / 1000, args.timeout, monitor)
                finally:
                    writes = monitor.finish() if monitor else None
                verify_output(output, revision)
                if before is not None:
                    after = snapshot(output)
                    run["output_changes"] = sorted(key for key in before.keys() | after.keys()
                                                    if before.get(key) != after.get(key))
                    run["output_write_monitor"] = writes
                runs[phase].append(run)
                print(f"{phase} {number + 1}/{count}: {run['seconds']:.3f}s, "
                      f"{run['peak_rss_bytes'] / 1024 ** 2:.1f} MiB", flush=True)
        report["summary"] = summarize(runs)
        failures = [f"{phase} p95 exceeds {limit}s" for phase, limit in LIMITS.items()
                    if report["summary"][phase]["p95_seconds"] > limit]
        if any(r["peak_rss_bytes"] > 768 * 1024 ** 2 for items in runs.values() for r in items):
            failures.append("Sampled process-group RSS exceeds 768 MiB")
        if any(r["output_changes"] or r["output_write_monitor"]["events"]
               or r["output_write_monitor"]["overflow"] for r in runs["noop"]):
            failures.append("No-op generated-tree writes/metadata changes detected (or inotify overflow)")
        report["source_sha256_after"] = source_digest()
        if report["source_sha256_after"] != report["environment"]["source_sha256"]:
            failures.append("Source changed during benchmark; results are not reproducible")
        if args.baseline:
            baseline = json.loads(args.baseline.read_text())
            if baseline["smoke"] != args.smoke or baseline["workload"] != json.loads(json.dumps(report["workload"])):
                raise ValueError("Baseline mode/workload differs from this benchmark")
            report["baseline"] = str(args.baseline.resolve())
            report["regressions_percent"] = {}
            for phase in runs:
                for metric in ("p95_seconds", "max_rss_mib"):
                    old = baseline["summary"][phase][metric]
                    percent = (report["summary"][phase][metric] / old - 1) * 100
                    report["regressions_percent"][f"{phase}.{metric}"] = percent
                    if percent > 20:
                        failures.append(f"{phase} {metric} regressed {percent:.1f}% (>20%)")
        report["gate_failures"] = failures
        report["limits"] = [
            "Cold clears fixture var/, generated output, TMPDIR and XDG cache, not OS page cache or vendor caches.",
            "Each run includes shell/PHP startup and the full command pipeline; setup, edit write and verification excluded.",
            "Polling and /proc/inotify collection add overhead; completion detection may lag by a sample interval plus collection time.",
            "RSS is sampled sum across the process group; shared pages double count; short peaks or detached children may be missed.",
            "Edit is one DTO property rename; not controller/config/catalog edits, watcher debounce, HMR or browser latency.",
            "Writes cover frontend/generated only, via inotify plus bytes/mtime/ctime/inode snapshots; cache/log writes are allowed.",
            "No browser, bundle transfer, eager catalog loading, typecheck, editor or 10k-key measurements.",
            "Baseline comparisons require the caller to use the same runner, dependencies and command; no noise/significance analysis.",
            "Dependencies are read-only-by-convention symlinks, not a sandbox; only run trusted commands/dependencies.",
            "Runner is not pinned or made idle by this script; nearest-rank p95 of five cold samples is their maximum.",
            "Smoke keeps full fixture scale but too few samples to qualify performance gates.",
        ]
        lines = ["# Liaison generation benchmark", "", f"Command: `{command}`", "",
                 f"Mode: {'SMOKE (not release evidence)' if args.smoke else 'full 5/30/30'}", "",
                 "Added workload: 100 controllers, 500 routes, 200 DTOs, 5 locales × 1,000 exported keys; existing fixture retained.", "",
                 "| Phase | Runs | p50 (s) | p95 (s) | Peak RSS (MiB) |", "|---|---:|---:|---:|---:|"]
        for phase, values in report["summary"].items():
            lines.append(f"| {phase} | {values['runs']} | {values['p50_seconds']:.3f} | "
                         f"{values['p95_seconds']:.3f} | {values['max_rss_mib']:.1f} |")
        events = sum(r["output_write_monitor"]["events"] for r in runs["noop"])
        changed = sorted({path for r in runs["noop"] for path in r["output_changes"]})
        lines += ["", f"No-op mutation events: {events}; distinct files with changed snapshots: {len(changed)}.",
                  *[f"- `{path}`" for path in changed], "",
                  "Gates: " + ("; ".join(failures) if failures else "met for observed samples"), "",
                  "## Limits", *[f"- {limit}" for limit in report["limits"]]]
        write(report_dir / "report.md", "\n".join(lines) + "\n")
        print("\n".join(lines))
        return 2 if failures and args.enforce_gates else 0
    except Exception as error:
        report["error"] = str(error)
        print(f"Benchmark failed: {error}", file=sys.stderr)
        return 1
    finally:
        write(report_dir / "report.json", json.dumps(report, indent=2) + "\n")
        if (work / "composer.log").exists():
            shutil.copy2(work / "composer.log", report_dir / "composer.log")
        if args.keep_fixture:
            print(f"Kept disposable fixture: {work}")
        else:
            shutil.rmtree(work)


if __name__ == "__main__":
    sys.exit(main())
