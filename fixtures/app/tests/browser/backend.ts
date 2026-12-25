/* oxlint-disable promise/avoid-new -- Adapt callback-only socket and child-process lifecycle APIs. */
import { spawn } from "node:child_process";
import { once } from "node:events";
import { mkdir, mkdtemp, rm } from "node:fs/promises";
import { createServer } from "node:net";
import type { AddressInfo } from "node:net";
import { tmpdir } from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";

const app = fileURLToPath(new URL("../../", import.meta.url));

const freePort = async () => {
  const socket = createServer();
  socket.listen(0, "127.0.0.1");
  await once(socket, "listening");
  // SAFETY: after listening, listen(port, host) has a TCP AddressInfo, not a Unix socket.
  const address = socket.address() as AddressInfo;

  await new Promise<void>((resolve, reject) => {
    socket.close((error) => (error ? reject(error) : resolve()));
  });

  return address.port;
};

const startServer = (
  command: string,
  args: string[],
  env: NodeJS.ProcessEnv,
  listening: string
) => {
  const child = spawn(command, args, {
    cwd: app,
    env,
    stdio: ["ignore", "pipe", "pipe"],
  });

  const closed = new Promise<void>((resolve) => {
    child.once("close", () => resolve());
  });

  let output = "";

  const ready = new Promise<void>((resolve, reject) => {
    const timeout = setTimeout(() => {
      reject(new Error(`Server startup timed out: ${output}`));
    }, 15_000);

    const capture = (chunk: Buffer) => {
      output += chunk.toString();

      // Only this child's successful bind permits probing its URL. A port
      // claimed between freePort() and spawn() fails rather than being reused.
      if (output.includes(listening)) {
        clearTimeout(timeout);
        resolve();
      }
    };

    child.stdout.on("data", capture);
    child.stderr.on("data", capture);
    child.once("error", (error) => {
      clearTimeout(timeout);
      reject(error);
    });
    child.once("close", (code, signal) => {
      clearTimeout(timeout);
      reject(new Error(`Server exited (${code ?? signal}): ${output}`));
    });
  });

  return {
    ready,
    stop: async () => {
      if (child.exitCode === null && child.signalCode === null) {
        child.kill();
      }

      const timeout = setTimeout(() => child.kill("SIGKILL"), 5000);

      try {
        await closed;
      } finally {
        clearTimeout(timeout);
      }
    },
  };
};

/** Every test owns its servers, database, sessions, uploads and kernel cache. */
export const startBackend = async (
  onFinished: (cleanup: () => Promise<void>) => void,
  framework?: string
) => {
  const directory = await mkdtemp(path.join(tmpdir(), "liaison-browser-"));

  const environment =
    framework ?? path.basename(directory).replaceAll("-", "_");

  const servers: ReturnType<typeof startServer>[] = [];
  // Register before starting anything: startup and assertion failures both clean up.
  onFinished(async () => {
    try {
      await Promise.all(servers.map((server) => server.stop()));
    } finally {
      await Promise.all([
        rm(directory, { recursive: true, force: true }),
        rm(path.join(app, "var/cache", environment), {
          recursive: true,
          force: true,
        }),
      ]);
    }
  });
  const sessions = path.join(directory, "sessions");
  const uploads = path.join(directory, "uploads");
  await Promise.all([mkdir(sessions), mkdir(uploads)]);
  const rendererPort = await freePort();
  const renderer = `http://127.0.0.1:${rendererPort}`;

  const env: NodeJS.ProcessEnv = {
    ...process.env,
    APP_ENV: environment,
    SYMFONY_TRUSTED_PROXIES: "127.0.0.1",
    SYMFONY_TRUSTED_HEADERS:
      "x-forwarded-prefix,x-forwarded-proto,x-forwarded-port",
    LIAISON_PROJECTS_DATABASE: path.join(directory, "projects.sqlite"),
    LIAISON_SSR: "1",
    LIAISON_SSR_URL: renderer,
    LIAISON_SSR_HOST: "127.0.0.1",
    LIAISON_SSR_PORT: String(rendererPort),
  };

  // Workers outlive the parent PHP process and could keep disposable files open.
  delete env.PHP_CLI_SERVER_WORKERS;

  const ssr = startServer(
    process.execPath,
    [framework ? `var/${framework}-ssr/ssr.js` : "var/ssr/ssr.js"],
    env,
    "Inertia SSR server started."
  );

  servers.push(ssr);
  await ssr.ready;
  const port = await freePort();
  const origin = `http://127.0.0.1:${port}`;

  const php = startServer(
    "php",
    [
      "-d",
      `session.save_path=${sessions}`,
      "-d",
      `upload_tmp_dir=${uploads}`,
      "-S",
      `127.0.0.1:${port}`,
      "-t",
      "public",
    ],
    env,
    `http://127.0.0.1:${port}) started`
  );

  servers.push(php);
  await php.ready;

  const response = await fetch(`${origin}/login`, {
    signal: AbortSignal.timeout(15_000),
  });

  if (!response.ok) {
    throw new Error(`Backend startup returned HTTP ${response.status}.`);
  }

  return { origin, renderer, stopRenderer: ssr.stop };
};
