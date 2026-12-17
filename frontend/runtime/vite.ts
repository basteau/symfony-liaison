import { execFile } from "node:child_process";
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
  configureServer({ config, watcher }) {
    const roots = watch.map((dir) =>
      normalizePath(path.resolve(config.root, projectDir, dir))
    );

    watcher.add(roots);
    let running = false;
    let pending = false;

    // Coalesce edits made while generation is running.
    const generate = async (): Promise<void> => {
      if (running) {
        pending = true;

        return;
      }

      running = true;

      try {
        await run(command[0], command.slice(1), { cwd: config.root });
      } catch (error) {
        config.logger.error(String(error));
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
