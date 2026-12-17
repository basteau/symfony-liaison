import createServer from "@inertiajs/vue3/server";

import type { LiaisonOptions } from "./app.js";
import { renderPage } from "./render.js";

export const serve = (options: LiaisonOptions) =>
  createServer((page) => renderPage(options, page), {
    host: process.env.LIAISON_SSR_HOST ?? "127.0.0.1",
    port: Number(process.env.LIAISON_SSR_PORT ?? 13_714),
  });
