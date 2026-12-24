import type { Page } from "@inertiajs/core";
import { createInertiaApp } from "@inertiajs/vue3";
import { createSSRApp, h } from "vue";
import { renderToString } from "vue/server-renderer";

import { preparePage } from "./app.js";
import type { LiaisonOptions } from "./app.js";

// Inertia Vue stores usePage() and the head manager at module scope.
let idle = Promise.resolve(null);
let stalled = false;

let pending = 0;
const capacity = 16;

const within = async <T>(
  name: string,
  deadline: number,
  start: () => Promise<T>
): Promise<T> => {
  // Timing out the response cannot cancel Vue's async setup.
  if (stalled) {
    throw new Error(
      "[Liaison] A previous render is still running after timeout."
    );
  }

  const remaining = deadline - Date.now();

  if (remaining <= 0) {
    throw new Error(`[Liaison] ${name} expired in the render queue.`);
  }

  let watchdog: NodeJS.Timeout | undefined;

  const work = start().finally(() => {
    clearTimeout(watchdog);
    stalled = false;
  });

  let timer: ReturnType<typeof setTimeout> | undefined;

  // oxlint-disable-next-line promise/avoid-new -- A timer has no promise to return.
  const expired = new Promise<never>((_resolve, reject) => {
    timer = setTimeout(() => {
      stalled = true;
      // Give late setup a chance to finish before the supervisor replaces this worker.
      watchdog = setTimeout(() => process.exit(1), 5000);
      reject(
        new Error(
          `[Liaison] ${name}.vue did not finish rendering before the deadline. Check its async setup.`
        )
      );
    }, remaining);
  });

  try {
    return await Promise.race([work, expired]);
  } finally {
    clearTimeout(timer);
  }
};

export const renderPage = async (
  options: LiaisonOptions,
  page: Page,
  deadline = Date.now() + 1000
) => {
  if (pending >= capacity) {
    throw new Error("[Liaison] Render queue full.");
  }

  pending += 1;

  const result = idle.then(() =>
    within(page.component, deadline, async () => {
      const { install, ...view } = await preparePage(options, page);

      if (Date.now() >= deadline) {
        throw new Error(
          `[Liaison] ${page.component} expired during preparation.`
        );
      }

      return createInertiaApp({
        page,
        render: renderToString,
        ...view,
        setup({ App, props, plugin }) {
          const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
          app.config.throwUnhandledErrorInProduction = true;
          install(app);

          return app;
        },
      });
    })
  );

  idle = result.then(() => null).catch(() => null);

  try {
    return await result;
  } finally {
    pending -= 1;
  }
};
