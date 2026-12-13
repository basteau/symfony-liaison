import { createInertiaApp } from "@inertiajs/vue3";
import createServer from "@inertiajs/vue3/server";
import { installLiaison } from "@kuleuven/liaison-vue";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";

import { preparePage } from "./context";

createServer(
  async (page) => {
    const { context, layout, resolve } = await preparePage(page);

    return createInertiaApp({
      page,
      render: renderToString,
      layout,
      resolve,
      setup({ App, props, plugin }) {
        const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
        installLiaison(app, context);

        return app;
      },
    });
  },
  {
    host: process.env.LIAISON_SSR_HOST ?? "127.0.0.1",
    port: Number(process.env.LIAISON_SSR_PORT ?? 13_714),
  }
);
