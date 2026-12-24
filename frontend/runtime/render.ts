import type { Page } from "@inertiajs/core";
import { createInertiaApp } from "@inertiajs/vue3";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";

import { preparePage } from "./app.js";
import type { LiaisonOptions } from "./app.js";

// Inertia Vue stores usePage() and the head manager at module scope.
let idle = Promise.resolve(null);
let stalled = false;

const timeout = 5000;

const within = async <T>(name: string, start: () => Promise<T>): Promise<T> => {
  // Timing out the response cannot cancel Vue's async setup.
  if (stalled) {
    throw new Error(
      "[Liaison] A previous render is still running after timeout."
    );
  }

  const work = start().finally(() => {
    stalled = false;
  });

  let timer: ReturnType<typeof setTimeout> | undefined;

  // oxlint-disable-next-line promise/avoid-new -- A timer has no promise to return.
  const expired = new Promise<never>((_resolve, reject) => {
    timer = setTimeout(() => {
      stalled = true;
      reject(
        new Error(
          `[Liaison] ${name}.vue did not finish rendering within ${timeout / 1000} seconds. Check its async setup.`
        )
      );
    }, timeout);
  });

  try {
    return await Promise.race([work, expired]);
  } finally {
    clearTimeout(timer);
  }
};

export const renderPage = async (options: LiaisonOptions, page: Page) => {
  const { install, ...view } = await preparePage(options, page);

  // Only serialize rendering. Page modules and translations can load in parallel.
  const result = idle.then(() =>
    within(page.component, () =>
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
    )
  );

  idle = result.then(() => null).catch(() => null);

  return result;
};
