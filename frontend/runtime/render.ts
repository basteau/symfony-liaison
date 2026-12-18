import type { Page } from "@inertiajs/core";
import { createInertiaApp } from "@inertiajs/vue3";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";

import { preparePage } from "./app.js";
import type { LiaisonOptions } from "./app.js";

// Inertia Vue stores usePage() and the head manager at module scope.
let idle = Promise.resolve(null);

export const renderPage = async (options: LiaisonOptions, page: Page) => {
  const { install, ...view } = await preparePage(options, page);

  // Only serialize rendering. Page modules and translations can load in parallel.
  const result = idle.then(() =>
    createInertiaApp({
      page,
      render: renderToString,
      ...view,
      setup({ App, props, plugin }) {
        const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
        app.config.throwUnhandledErrorInProduction = true;
        install(app);

        return app;
      },
    })
  );

  // A failed render rejects its own request and releases the next one.
  idle = result.then(() => null).catch(() => null);

  return result;
};
