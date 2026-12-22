import { execFile } from "node:child_process";
import type { ExecFileException } from "node:child_process";
import path from "node:path";
import { promisify } from "node:util";

import type { Plugin } from "vite";
import { normalizePath } from "vite";

const run = promisify(execFile);

interface WatchOptions {
  projectDir?: string;
  watch?: string[];
  command?: [string, ...string[]];
}

export const liaison = ({
  projectDir = "..",
  watch = ["src", "config", "translations"],
  command = [process.execPath, "--run", "generate"],
}: WatchOptions = {}): Plugin => ({
  name: "symfony-liaison",
  apply: "serve",
  configureServer({ config, watcher, ws }) {
    const roots = watch.map((dir) =>
      normalizePath(path.resolve(config.root, projectDir, dir))
    );

    watcher.add(roots);
    let running = false;
    let pending = false;
    let failure: string | undefined;

    const showFailure = () => {
      if (failure) {
        ws.send({ type: "error", err: { message: failure, stack: "" } });
      }
    };

    // A reload removes the overlay, so show the error again until it is fixed.
    ws.on("connection", showFailure);

    // Coalesce edits made while generation is running.
    const generate = async (): Promise<void> => {
      if (running) {
        pending = true;

        return;
      }

      running = true;

      try {
        await run(command[0], command.slice(1), { cwd: config.root });

        if (failure) {
          // Remove the overlay, also when the types are the same as before the error.
          ws.send({ type: "full-reload" });
        }

        failure = undefined;
      } catch (error) {
        // SAFETY: execFile rejects with the command's output, or without it when the command is missing.
        const { stderr, message: fallback } = error as ExecFileException;

        failure = `Liaison could not generate the TypeScript files.\n${stderr || fallback}`;
        config.logger.error(failure);
        showFailure();
      }

      running = false;

      if (pending) {
        pending = false;
        void generate();
      }
    };

    watcher.on("all", (event, file) => {
      const absolute = normalizePath(path.resolve(config.root, file));

      if (
        event !== "addDir" &&
        event !== "unlinkDir" &&
        roots.some((root) => absolute.startsWith(`${root}/`)) &&
        !absolute.endsWith("/config/reference.php")
      ) {
        void generate();
      }
    });
  },
});
