import { execFile } from "node:child_process";
import path from "node:path";
import { promisify } from "node:util";

import type { Plugin } from "vite";
import { normalizePath } from "vite";

const sources =
  /^(?:src\/.*\.php|config\/.*\.(?:php|ya?ml|xml)|translations\/.+)$/u;

const run = promisify(execFile);

export const liaison = (): Plugin => ({
  name: "symfony-liaison",
  apply: "serve",
  configureServer({ config, watcher }) {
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
        await run("pnpm", ["run", "generate"], { cwd: config.root });
      } catch (error) {
        config.logger.error(String(error));
      }

      running = false;

      if (pending) {
        pending = false;
        await generate();
      }
    };

    watcher.on("all", async (event, file) => {
      if (
        event !== "addDir" &&
        event !== "unlinkDir" &&
        sources.test(normalizePath(path.relative(config.root, file)))
      ) {
        await generate();
      }
    });
  },
});
