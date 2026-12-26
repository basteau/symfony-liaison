import { execFile } from "node:child_process";
import type { ExecFileException } from "node:child_process";
import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import path from "node:path";
import { promisify } from "node:util";

const run = promisify(execFile);

// Embed the same client fingerprint that Symfony uses for Inertia visits.
export const ssrDefine = (entrypoints: string) => ({
  __LIAISON_BUILD__: JSON.stringify(
    createHash("sha256").update(readFileSync(entrypoints)).digest("hex")
  ),
});

const normalizePath = (file: string) => file.replaceAll("\\", "/");

// Structural types deliberately avoid resolving Vite from the Composer vendor
// directory, both when loading this file and when the host runs vue-tsc.
interface LiaisonServer {
  config: {
    root: string;
    logger: Record<"error" | "warn", (message: string) => void>;
  };
  watcher: {
    add: (paths: string[]) => void;
    on: (event: "all", listener: (event: string, file: string) => void) => void;
    off: (
      event: "all",
      listener: (event: string, file: string) => void
    ) => void;
  };
  ws: {
    send: (
      payload:
        | { type: "error"; err: { message: string; stack: string } }
        | { type: "full-reload" }
    ) => void;
    on: (event: "connection", listener: () => void) => void;
    off: (event: "connection", listener: () => void) => void;
  };
}

interface WatchOptions {
  projectDir?: string;
  /** Project-relative roots or single-segment globs. Include custom Twig roots here. */
  watch?: string[];
  /** Relative to the Vite root. Never watch the generation output itself. */
  generatedDir?: string;
  command?: [string, ...string[]];
}

export const liaison = ({
  projectDir = "..",
  watch = [
    "src",
    "frontend/pages",
    "config",
    "templates",
    "translations",
    "modules",
    "composer.json",
    "composer.lock",
    "phpstan.neon",
    "phpstan.neon.dist",
    "bin/console",
    "vendor/basteau/symfony-liaison",
  ],
  generatedDir = "generated",
  command = [process.execPath, "--run", "generate"],
}: WatchOptions = {}) => {
  let dispose: (() => Promise<void>) | undefined;

  return {
    name: "symfony-liaison",
    config(config: { root?: string }) {
      const generated = normalizePath(
        path.resolve(config.root ?? process.cwd(), generatedDir)
      );

      return {
        resolve: {
          alias: [
            {
              find: /^#liaison\/(?<module>.+)$/u,
              replacement: `${generated}/$1.ts`,
            },
            { find: "#liaison", replacement: `${generated}/liaison.ts` },
          ],
          // Pages outside the frontend package share its framework and Inertia adapter.
          dedupe: [
            "vue",
            "react",
            "react-dom",
            "svelte",
            "@inertiajs/core",
            "@inertiajs/vue3",
            "@inertiajs/react",
            "@inertiajs/svelte",
            "@symfony/ux-router",
            "@symfony/ux-translator",
          ],
        },
      };
    },
    configureServer({ config, watcher, ws }: LiaisonServer) {
      // Chokidar does not expand globs. Watch the stable parent, including modules
      // that do not exist yet, and let generation apply the configured patterns.
      const roots = [
        ...watch.map((dir) =>
          normalizePath(
            path.resolve(config.root, projectDir, dir.split("*")[0] || ".")
          ).replace(/\/$/u, "")
        ),
        ...[
          "package.json",
          "pnpm-lock.yaml",
          "package-lock.json",
          "yarn.lock",
          "vite.config.mts",
          "tsconfig.json",
        ].map((file) => normalizePath(path.resolve(config.root, file))),
      ];

      const generated = normalizePath(path.resolve(config.root, generatedDir));

      watcher.add(roots);
      let running: Promise<void> | undefined;
      let pending = false;
      let closed = false;
      let timer: ReturnType<typeof setTimeout> | undefined;
      let failure: string | undefined;
      let warning = "";

      const showFailure = () => {
        if (failure) {
          ws.send({ type: "error", err: { message: failure, stack: "" } });
        }
      };

      // A reload removes the overlay, so show it again until generation recovers.
      ws.on("connection", showFailure);

      const generate = async (): Promise<void> => {
        try {
          const { stderr } = await run(command[0], command.slice(1), {
            cwd: config.root,
          });

          if (stderr.trim() && stderr !== warning) {
            config.logger.warn(stderr.trim());
          }

          warning = stderr;

          if (!closed && failure) {
            ws.send({ type: "full-reload" });
          }

          failure = undefined;
        } catch (error) {
          // SAFETY: execFile rejects with output, or only a message for a missing command.
          const { stderr, message: fallback } = error as ExecFileException;
          failure = `Liaison could not generate the TypeScript files.\n${stderr || fallback}`;

          if (!closed) {
            config.logger.error(failure);
            showFailure();
          }
        }
      };

      const start = () => {
        if (closed) {
          return;
        }

        if (running) {
          pending = true;

          return;
        }

        running = generate().finally(() => {
          running = undefined;

          if (pending) {
            pending = false;
            start();
          }
        });
      };

      const changed = (_event: string, file: string) => {
        const absolute = normalizePath(path.resolve(config.root, file));

        if (
          absolute === generated ||
          absolute.startsWith(`${generated}/`) ||
          absolute.endsWith("/config/reference.php") ||
          absolute
            .split("/")
            .some((part) => part === "node_modules" || part === ".git") ||
          !roots.some(
            (root) => absolute === root || absolute.startsWith(`${root}/`)
          )
        ) {
          return;
        }

        clearTimeout(timer);
        timer = setTimeout(start, 40);
      };

      watcher.on("all", changed);
      dispose = async () => {
        closed = true;
        clearTimeout(timer);
        watcher.off("all", changed);
        ws.off("connection", showFailure);
        await running;
      };
    },
    closeBundle: () => dispose?.(),
  };
};
