import { execFile } from "node:child_process";
import {
  copyFile,
  cp,
  mkdir,
  mkdtemp,
  readFile,
  rm,
  symlink,
  writeFile,
} from "node:fs/promises";
import { tmpdir } from "node:os";
import path from "node:path";
import { setTimeout as delay } from "node:timers/promises";
import { pathToFileURL } from "node:url";
import { promisify } from "node:util";

import { build, createServer } from "vite";
import { describe, expect, it, onTestFinished as afterTest, vi } from "vitest";

import { liaison } from "../../frontend/runtime/vite.js";

describe("Vite development server", () => {
  it.each(["vue", "react", "svelte"] as const)(
    "builds an installed nested %s frontend with module pages and host-only peers",
    async (framework) => {
      const project = await mkdtemp(
        path.join(tmpdir(), "liaison-install-build-")
      );

      afterTest(() => rm(project, { recursive: true }));
      const vendor = path.join(project, "vendor/basteau/symfony-liaison");

      // A real directory, not a Composer path symlink into this workspace.
      await Promise.all(
        [
          "liaison/src/InstallCommand.php",
          "frontend/runtime/vite.ts",
          `frontend/${framework}`,
        ].map((file) =>
          cp(path.resolve(file), path.join(vendor, file), {
            recursive: true,
            filter: (source) =>
              !/\/(?:node_modules|generated|dist)$/u.test(source),
          })
        )
      );

      const { file, source, checker } = {
        vue: {
          file: "Show.vue",
          checker: "vue-tsc/bin/vue-tsc.js",
          source: `<script setup lang="ts">
            import { ref } from "vue";
            import { Head } from "@inertiajs/vue3";
            import { start } from "#liaison";
            const count = ref(0);
            </script><template><Head title="Catalog" /><p>{{ count }} {{ !!start }}</p></template>`,
        },
        react: {
          file: "Show.tsx",
          checker: "typescript/bin/tsc",
          source: `import { useState } from "react";
            import { Head } from "@inertiajs/react";
            import { start } from "#liaison";
            export default function Show() {
              const [count] = useState(0);
              return <><Head title="Catalog" /><p>{count} {String(!!start)}</p></>;
            }`,
        },
        svelte: {
          file: "Show.svelte",
          checker: "svelte-check/bin/svelte-check",
          source: `<script lang="ts">
            import { Link } from "@inertiajs/svelte";
            import { start } from "#liaison";
            const count = $state(0);
            </script><Link href="/">{count} {!!start}</Link>`,
        },
      }[framework];

      const module = path.join(project, "modules/Catalog/UI/Pages", file);
      await mkdir(path.dirname(module), { recursive: true });
      await writeFile(module, source);
      const run = promisify(execFile);
      await run("php", [
        "-r",
        `
        require ${JSON.stringify(path.resolve("vendor/autoload.php"))};
        require ${JSON.stringify(path.join(vendor, "liaison/src/InstallCommand.php"))};
        $project = ${JSON.stringify(project)};
        $layout = new Basteau\\Liaison\\ProjectLayout('ui/web', pages: ['ui/web/screens', 'modules/*/UI/Pages']);
        $command = new Symfony\\Component\\Console\\Tester\\CommandTester(new Basteau\\Liaison\\InstallCommand($project, $layout));
        if ($command->execute(['framework' => '${framework}']) !== 0) { throw new RuntimeException($command->getDisplay()); }
        $generator = new Basteau\\Liaison\\Generation\\ContractGenerator($layout, $project);
        Basteau\\Liaison\\Generation\\GeneratedFiles::write($project . '/ui/web/generated', $generator->generate(new Symfony\\Component\\Routing\\RouteCollection()));
      `,
      ]);
      const root = path.join(project, "ui/web");
      const modules = path.resolve("frontend", framework, "node_modules");
      await symlink(modules, path.join(root, "node_modules"), "dir");
      await expect(
        readFile(path.join(root, "generated/pages.ts"), "utf-8")
      ).resolves.toContain("'Catalog/Show'");
      await run(
        process.execPath,
        [
          path.join(modules, checker),
          ...(framework === "svelte"
            ? ["--tsconfig", "./tsconfig.json"]
            : ["--noEmit"]),
        ],
        { cwd: root }
      );
      const assets = path.join(project, "public/liaison");
      await mkdir(assets, { recursive: true });
      await writeFile(path.join(assets, "host.txt"), "host-owned");
      const configFile = path.join(root, "vite.config.mts");
      await build({ configFile, logLevel: "silent" });
      await expect(
        readFile(path.join(assets, "host.txt"), "utf-8")
      ).resolves.toBe("host-owned");

      const entrypoints = JSON.parse(
        await readFile(path.join(assets, "entrypoints.json"), "utf-8")
      );

      expect(entrypoints.entryPoints.liaison.js.length).toBeGreaterThan(0);
      await build({
        configFile,
        logLevel: "silent",
        build: { ssr: path.join(root, "ssr.ts") },
      });
      await expect(
        readFile(path.join(root, "dist/ssr/ssr.js"), "utf-8")
      ).resolves.toContain("13714");
    },
    30_000
  );

  it("loads the Composer-owned glue without vendor-local Node peers", async ({
    onTestFinished,
  }) => {
    const vendor = await mkdtemp(path.join(tmpdir(), "liaison-vendor-"));
    onTestFinished(() => rm(vendor, { recursive: true }));
    const plugin = path.join(vendor, "vite.ts");
    await copyFile(path.resolve("frontend/runtime/vite.ts"), plugin);

    const { stdout } = await promisify(execFile)(
      process.execPath,
      [
        "--input-type=module",
        "-e",
        `const { liaison } = await import(${JSON.stringify(pathToFileURL(plugin).href)}); console.log(liaison().name);`,
      ],
      { cwd: vendor }
    );

    expect(stdout.trim()).toBe("symfony-liaison");
  });

  it.each([false, true])(
    "resolves generated namespaces and runtime for client/SSR builds (SSR=%s)",
    async (ssr) => {
      const project = await mkdtemp(path.join(tmpdir(), "liaison-build-"));
      afterTest(() => rm(project, { recursive: true }));
      const root = path.join(project, "ui/web");
      await mkdir(path.join(root, "generated/App/Controller"), {
        recursive: true,
      });
      await mkdir(path.join(root, "generated/runtime"));
      await writeFile(
        path.join(root, "generated/liaison.ts"),
        'export const facade = "facade";'
      );
      await writeFile(
        path.join(root, "generated/App/Controller/Projects.js"),
        'export const action = "action";'
      );
      await writeFile(
        path.join(root, "generated/runtime/index.ts"),
        'export const runtime = "client";'
      );
      await writeFile(
        path.join(root, "generated/server.ts"),
        'export const runtime = "server";'
      );
      await writeFile(
        path.join(root, "app.ts"),
        `
      import { facade } from "#liaison";
      import { action } from "#liaison/App/Controller/Projects";
      import { runtime } from "#liaison/${ssr ? "server" : "runtime/index"}";
      console.log(facade, action, runtime);
    `
      );

      const result = await build({
        configFile: false,
        root,
        logLevel: "silent",
        plugins: [liaison()],
        build: {
          write: false,
          minify: false,
          ...(ssr
            ? { ssr: path.join(root, "app.ts") }
            : { rollupOptions: { input: path.join(root, "app.ts") } }),
        },
      });

      const outputs = Array.isArray(result) ? result : [result];

      const code = outputs
        .flatMap((output) => ("output" in output ? output.output : []))
        .filter((output) => output.type === "chunk")
        .map((output) => output.code)
        .join("\n");

      expect(code).toContain('"facade"');
      expect(code).toContain('"action"');
      expect(code).toContain(ssr ? '"server"' : '"client"');
    }
  );

  it("coalesces module/config/lock/template edits, serializes generation and ignores its own output", async ({
    onTestFinished,
  }) => {
    const project = await mkdtemp(path.join(tmpdir(), "liaison-watch-"));
    const root = path.join(project, "ui/web");
    await mkdir(root, { recursive: true });
    const log = path.join(project, "runs.log");

    const command = `
      const fs = require("node:fs");
      fs.closeSync(fs.openSync("../../running", "wx"));
      fs.appendFileSync("../../runs.log", "start\\n");
      setTimeout(() => {
        fs.appendFileSync("../../runs.log", "end\\n");
        fs.unlinkSync("../../running");
      }, 160);
    `;

    const server = await createServer({
      configFile: false,
      logLevel: "silent",
      root,
      server: { middlewareMode: true, ws: false },
      plugins: [
        liaison({
          projectDir: "../..",
          watch: [
            "modules/*/UI/Pages",
            "config",
            "composer.lock",
            "custom-twig",
            "ui/web",
          ],
          command: [process.execPath, "-e", command],
        }),
      ],
    });

    onTestFinished(async () => {
      await server.close();
      await rm(project, { recursive: true });
    });
    const send = vi.spyOn(server.ws, "send");
    server.watcher.emit(
      "all",
      "unlink",
      path.join(project, "modules/Catalog/UI/Pages/Show.vue")
    );
    await vi.waitFor(
      async () => await expect(readFile(log, "utf-8")).resolves.toBe("start\n")
    );

    for (let edit = 0; edit < 20; edit += 1) {
      const file = [
        "config/serializer.yaml",
        "composer.lock",
        "custom-twig/app.html.twig",
        "modules/New/UI/Pages/Show.vue",
      ][edit % 4];

      server.watcher.emit("all", "change", path.join(project, file));
    }

    await vi.waitFor(
      async () =>
        await expect(readFile(log, "utf-8")).resolves.toBe(
          "start\nend\nstart\nend\n"
        )
    );
    server.watcher.emit(
      "all",
      "change",
      path.join(root, "generated/runtime/index.ts")
    );
    server.watcher.emit(
      "all",
      "change",
      path.join(project, "config/reference.php")
    );
    server.watcher.emit(
      "all",
      "change",
      path.join(root, "node_modules/peer/index.js")
    );
    // Give an incorrectly scheduled third run time to become observable.
    await delay(200);
    await expect(readFile(log, "utf-8")).resolves.toBe(
      "start\nend\nstart\nend\n"
    );
    expect(send).not.toHaveBeenCalledWith(
      expect.objectContaining({ type: "error" })
    );
  });

  it("shows a failed generation in the browser and reloads after the fix", async ({
    onTestFinished,
  }) => {
    const project = await mkdtemp(path.join(tmpdir(), "liaison-vite-"));
    const controller = path.join(project, "src/Controller.php");
    await mkdir(path.dirname(controller));
    await mkdir(path.join(project, "frontend"));

    const command = String.raw`
      require ${JSON.stringify(path.resolve("vendor/autoload.php"))};
      use Basteau\Liaison\Generation\{ContractGenerator, GenerateCommand};
      use Symfony\Component\Console\{Input\ArrayInput, Output\ConsoleOutput};
      use Symfony\Component\Routing\{Loader\PhpFileLoader, Router};
      $root = dirname(getcwd());
      $loader = new PhpFileLoader(new Symfony\Component\Config\FileLocator($root));
      $router = new Router($loader, 'src/Controller.php');
      $command = new GenerateCommand($router, $root, 'en', new Basteau\Liaison\ProjectLayout(), new ContractGenerator(projectDir: $root));
      exit($command->run(new ArrayInput([]), new ConsoleOutput()));`;

    const setMethod = (method: string) =>
      writeFile(
        controller,
        String.raw`<?php
      use Symfony\Component\Routing\{Route, RouteCollection};
      class Reports {
          public function download(int $id): Symfony\Component\HttpFoundation\BinaryFileResponse {}
      }
      $routes = new RouteCollection();
      $routes->add('download', new Route('/files/{id}', ['_controller' => 'Reports::download', '_liaison' => true], methods: ['${method}']));
      return $routes;`
      );

    const server = await createServer({
      configFile: false,
      logLevel: "silent",
      root: path.join(project, "frontend"),
      server: { middlewareMode: true, ws: false },
      plugins: [liaison({ command: ["php", "-r", command] })],
    });

    onTestFinished(async () => {
      await server.close();
      await rm(project, { recursive: true });
    });

    const send = vi.spyOn(server.ws, "send");
    await setMethod("POST");
    await vi.waitFor(
      () =>
        expect(send).toHaveBeenCalledWith({
          type: "error",
          err: {
            message: expect.stringContaining(
              "[POST /files/{id}]: Declare RedirectResponse"
            ),
            stack: "",
          },
        }),
      { timeout: 5000 }
    );

    const generated = path.join(
      project,
      "frontend/generated/Reports/download.d.ts"
    );

    await expect(readFile(generated)).rejects.toMatchObject({ code: "ENOENT" });
    await setMethod("GET");
    await vi.waitFor(
      () => expect(send).toHaveBeenLastCalledWith({ type: "full-reload" }),
      { timeout: 5000 }
    );
    const snapshot = await readFile(generated, "utf-8");
    expect(snapshot).toContain("params: { id: number }");
    send.mockClear();
    await setMethod("OPTIONS");
    await vi.waitFor(
      () =>
        expect(send).toHaveBeenCalledWith(
          expect.objectContaining({ type: "error" })
        ),
      { timeout: 5000 }
    );
    await expect(readFile(generated, "utf-8")).resolves.toBe(snapshot);
  }, 15_000);

  it("shows a failed type check until a component fixes it", async ({
    onTestFinished,
  }) => {
    const project = await mkdtemp(path.join(tmpdir(), "liaison-types-"));
    const root = path.join(project, "frontend");
    const component = path.join(root, "components/Name.vue");
    await mkdir(path.dirname(component), { recursive: true });
    await mkdir(path.join(project, "src"));
    await writeFile(component, "old");

    const command = `
      console.log("Generated Liaison contracts in frontend/generated/.");
      if (require("node:fs").readFileSync("components/Name.vue", "utf-8") === "old") {
        console.log("components/Name.vue(1,1): error TS2339");
        console.log("more\\n".repeat(50));
        process.exit(1);
      }`;

    const server = await createServer({
      configFile: false,
      logLevel: "silent",
      root,
      server: { middlewareMode: true, ws: false },
      plugins: [liaison({ command: [process.execPath, "-e", command] })],
    });

    onTestFinished(async () => {
      await server.close();
      await rm(project, { recursive: true });
    });
    const send = vi.spyOn(server.ws, "send");
    await writeFile(path.join(project, "src/ProjectView.php"), "<?php");
    await vi.waitFor(
      () =>
        expect(send).toHaveBeenCalledWith({
          type: "error",
          err: {
            message: `The type check failed.\ncomponents/Name.vue(1,1): error TS2339\n${"more\n".repeat(11)}…`,
            stack: "",
          },
        }),
      { timeout: 5000 }
    );
    await writeFile(component, "new");
    await vi.waitFor(
      () => expect(send).toHaveBeenLastCalledWith({ type: "full-reload" }),
      { timeout: 5000 }
    );
  });

  it("checks again after an edit during a failed check, but not after its own writes", async ({
    onTestFinished,
  }) => {
    const root = await mkdtemp(path.join(tmpdir(), "liaison-recheck-"));
    const component = path.join(root, "components/Name.vue");
    const runs = path.join(root, "var/runs");
    await mkdir(path.dirname(component));
    await mkdir(path.dirname(runs));
    await mkdir(path.join(root, "src"));
    await writeFile(component, "old");
    await writeFile(runs, "");

    const command = `
      const fs = require("node:fs");
      const source = fs.readFileSync("components/Name.vue", "utf-8");
      fs.appendFileSync("var/runs", "x");
      setTimeout(() => {
        fs.writeFileSync("var/cache", String(Date.now()));
        console.log("Generated Liaison contracts in generated/.");
        process.exit(source === "old" ? 1 : 0);
      }, 400);`;

    const server = await createServer({
      configFile: false,
      logLevel: "silent",
      root,
      server: { middlewareMode: true, ws: false },
      plugins: [
        liaison({
          projectDir: ".",
          command: [process.execPath, "-e", command],
        }),
      ],
    });

    onTestFinished(async () => {
      await server.close();
      await rm(root, { recursive: true });
    });
    const send = vi.spyOn(server.ws, "send");

    const started = (count: number) =>
      vi.waitFor(
        async () =>
          await expect(readFile(runs, "utf-8")).resolves.toBe(
            "x".repeat(count)
          ),
        { interval: 20, timeout: 5000 }
      );

    await writeFile(path.join(root, "src/View.php"), "1");
    await started(1);
    await writeFile(component, "new");
    await vi.waitFor(
      () => expect(send).toHaveBeenLastCalledWith({ type: "full-reload" }),
      { timeout: 5000 }
    );
    await started(2);

    await writeFile(component, "old");
    await delay(300);
    await writeFile(path.join(root, "src/View.php"), "2");
    await started(3);
    await delay(1500);
    await expect(readFile(runs, "utf-8")).resolves.toBe("xxx");
  }, 15_000);
});
