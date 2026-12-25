import { router } from "@inertiajs/core";
import type { InertiaAppSSRResponse, Page } from "@inertiajs/core";

import { setContext } from "./context.js";

const capacity = 16;

const noop = () => null;

// Vue and Svelte register polls during setup, and a server render never unmounts.
router.poll = () => ({ start: noop, stop: noop, destroy: noop });

/**
 * Run what createInertiaApp() returns on the server, one page at a time: the request
 * context and the current page of Inertia's adapters both live at module scope.
 */
export const createRenderer = <R>(app: Promise<unknown>, render: R) => {
  let idle: Promise<unknown> = Promise.resolve();
  let stalled = false;
  let pending = 0;

  const renderPage = async (page: Page) => {
    try {
      // SAFETY: Without a page, every Inertia adapter returns this function on the server.
      const respond = (await app) as (
        page: Page,
        render: R
      ) => Promise<InertiaAppSSRResponse>;

      return await respond(page, render);
    } finally {
      setContext(undefined);
      stalled = false;
    }
  };

  const within = async (page: Page, deadline: number) => {
    // Timing out the response cannot cancel a component's async setup.
    if (stalled) {
      throw new Error(
        "[Liaison] A previous render is still running after timeout."
      );
    }

    const remaining = deadline - Date.now();

    if (remaining <= 0) {
      throw new Error(
        `[Liaison] ${page.component} expired in the render queue.`
      );
    }

    let timer: ReturnType<typeof setTimeout> | undefined;

    // oxlint-disable-next-line promise/avoid-new -- A timer has no promise to return.
    const expired = new Promise<never>((_resolve, reject) => {
      timer = setTimeout(() => {
        stalled = true;
        reject(
          new Error(
            `[Liaison] ${page.component} did not finish rendering before the deadline. Check its async setup.`
          )
        );
      }, remaining);
    });

    try {
      return await Promise.race([renderPage(page), expired]);
    } finally {
      clearTimeout(timer);
    }
  };

  return async (page: Page, deadline = Date.now() + 1000) => {
    if (pending >= capacity) {
      throw new Error("[Liaison] Render queue full.");
    }

    pending += 1;

    const result = idle.then(() => within(page, deadline));
    idle = result.then(() => null).catch(() => null);

    try {
      return await result;
    } finally {
      pending -= 1;
    }
  };
};
