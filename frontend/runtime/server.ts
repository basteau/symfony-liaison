import type { Page } from "@inertiajs/core";
import createServer from "@inertiajs/vue3/server";
import { defineComponent, h } from "vue";

import type { LiaisonOptions } from "./app.js";
import { renderPage } from "./render.js";

declare const __LIAISON_BUILD__: string;

// Exercise the normal queue and Inertia adapter without application data or a public route.
const probe: LiaisonOptions = {
  pages: {
    "": () =>
      Promise.resolve(
        defineComponent({ render: () => h("p", "liaison-ready") })
      ),
  },
  createContext: () =>
    Promise.resolve({
      routing: {},
      defaultLocale: "en",
      trans: undefined,
    }),
};

export const serve = (options: LiaisonOptions) =>
  createServer(
    async ({ deadline, ...page }: Page & { deadline?: number }) => {
      const rendered = await renderPage(
        page.component === "" ? probe : options,
        page,
        deadline
      );

      return { ...rendered, build: __LIAISON_BUILD__ };
    },
    {
      host: process.env.LIAISON_SSR_HOST ?? "127.0.0.1",
      port: Number(process.env.LIAISON_SSR_PORT ?? 13_714),
    }
  );
