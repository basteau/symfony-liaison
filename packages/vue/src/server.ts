import { createInertiaApp } from "@inertiajs/vue3";
import createServer from "@inertiajs/vue3/server";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";

import { preparePage } from "./app.js";
import type { LiaisonOptions } from "./app.js";

export const serve = (options: LiaisonOptions) =>
  createServer(
    async (page) => {
      const { install, ...view } = await preparePage(options, page);

      return createInertiaApp({
        page,
        render: renderToString,
        ...view,
        setup({ App, props, plugin }) {
          const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
          install(app);

          return app;
        },
      });
    },
    {
      host: process.env.LIAISON_SSR_HOST ?? "127.0.0.1",
      port: Number(process.env.LIAISON_SSR_PORT ?? 13_714),
    }
  );
