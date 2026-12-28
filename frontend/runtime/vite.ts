import { execFile } from "node:child_process";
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

const inside = (file: string, directory: string) =>
  file === directory || file.startsWith(`${directory}/`);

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

// Files and directories, relative to the Symfony project, that can change the generated types.
const sources = [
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
];

// Without an encoding option, execFile always decodes its output. The types of
// node 26 also allow buffers.
type CommandError = Error & { stdout?: string; stderr?: string };

/** What to show in the browser when the command fails. */
const explain = ({ stdout = "", stderr, message }: CommandError) => {
  // The type check only runs, and prints, after this line of liaison:generate.
  const [, types] = stdout.split(/^Generated Liaison contracts.*\n/mu);

  if (types === undefined) {
    return `Liaison could not generate the TypeScript files.\n${stderr || stdout || message}`;
  }

  const lines = types.trim().split("\n");
  const more = lines.length > 12 ? "\n…" : "";

  return `The type check failed.\n${lines.slice(0, 12).join("\n")}${more}`;
};

interface WatchOptions {
  projectDir?: string;
  /** More project-relative roots or single-segment globs, such as custom Twig roots. */
  watch?: string[];
  /** Relative to the Vite root. Never watch the generation output itself. */
  generatedDir?: string;
  /** Generates the types, and by default also checks them. */
  command?: [string, ...string[]];
}

export const liaison = ({
  projectDir = "..",
  watch = [],
  generatedDir = "generated",
  command = [process.execPath, "--run", "typecheck"],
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
              replacement: `${generated}/$1`,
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
        ...[...sources, ...watch].map((dir) =>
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

      const root = normalizePath(path.resolve(config.root));
      const generated = normalizePath(path.resolve(config.root, generatedDir));

      watcher.add(roots);
      let running: Promise<void> | undefined;
      let pending = false;
      let edited = false;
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
          failure = explain(error as CommandError);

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

        edited = false;
        running = generate().finally(() => {
          running = undefined;

          // An edit during a failed check may already contain the fix.
          if (pending || (edited && failure)) {
            pending = false;
            start();
          }
        });
      };

      const changed = (_event: string, file: string) => {
        const absolute = normalizePath(path.resolve(config.root, file));

        if (
          inside(absolute, generated) ||
          absolute.endsWith("/config/reference.php") ||
          absolute
            .split("/")
            .some((part) => part === "node_modules" || part === ".git")
        ) {
          return;
        }

        if (!roots.some((source) => inside(absolute, source))) {
          // The fix for a failed type check can be in any component. Other files, such
          // as the cache that the command writes to var/, must not start it again.
          if (
            !inside(absolute, root) ||
            !/\.(?:vue|svelte|tsx?)$/u.test(absolute)
          ) {
            return;
          }

          edited = true;

          if (!failure) {
            return;
          }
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
