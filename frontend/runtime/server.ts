import type { Page } from "@inertiajs/core";
import createServer from "@inertiajs/core/server";

import { createRenderer } from "./render.js";

declare const __LIAISON_BUILD__: string;

/** Serve an Inertia app with its framework's own render function. */
export const serve = <R>(app: Promise<unknown>, render: R) => {
  // As PID 1 in a container, Node.js ignores these signals unless they are handled.
  for (const signal of ["SIGINT", "SIGTERM"]) {
    process.once(signal, () => process.exit());
  }

  const renderPage = createRenderer(app, render);

  return createServer(
    async ({ deadline, ...page }: Page & { deadline?: number }) => {
      // liaison:doctor sends no component. It only compares the builds.
      const rendered =
        page.component === ""
          ? { head: [], body: "" }
          : await renderPage(page, deadline);

      return { ...rendered, build: __LIAISON_BUILD__ };
    },
    {
      host: process.env.LIAISON_SSR_HOST ?? "127.0.0.1",
      port: Number(process.env.LIAISON_SSR_PORT ?? 13_714),
    }
  );
};
