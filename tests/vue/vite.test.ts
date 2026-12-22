import { mkdir, mkdtemp, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";

import { createServer } from "vite";
import { describe, expect, it, vi } from "vitest";

import { liaison } from "../../frontend/runtime/vite.js";

describe("Vite development server", () => {
  it("shows a failed generation in the browser and reloads after the fix", async ({
    onTestFinished,
  }) => {
    const project = await mkdtemp(path.join(tmpdir(), "liaison-vite-"));
    const controller = path.join(project, "src/Controller.php");
    await mkdir(path.dirname(controller));
    await mkdir(path.join(project, "frontend"));

    // Stands in for liaison:generate, which also reads the PHP source.
    const command = `
      if (require("node:fs").readFileSync("../src/Controller.php", "utf8") === "broken") {
        console.error("Cannot find the controller");
        process.exit(1);
      }`;

    const server = await createServer({
      configFile: false,
      logLevel: "silent",
      root: path.join(project, "frontend"),
      server: { middlewareMode: true, ws: false },
      plugins: [liaison({ command: [process.execPath, "-e", command] })],
    });

    onTestFinished(async () => {
      await server.close();
      await rm(project, { recursive: true });
    });

    const send = vi.spyOn(server.ws, "send");
    await writeFile(controller, "broken");
    await vi.waitFor(
      () =>
        expect(send).toHaveBeenCalledWith({
          type: "error",
          err: {
            message: expect.stringContaining("Cannot find the controller"),
            stack: "",
          },
        }),
      { timeout: 5000 }
    );

    await writeFile(controller, "fixed");
    await vi.waitFor(
      () => expect(send).toHaveBeenLastCalledWith({ type: "full-reload" }),
      { timeout: 5000 }
    );
  }, 15_000);
});
