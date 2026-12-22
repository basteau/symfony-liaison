import type { Page } from "@inertiajs/core";
import { router, usePage } from "@inertiajs/vue3";
import { describe, expect, it, vi } from "vitest";
import { defineComponent, h } from "vue";
import type { DefineComponent } from "vue";

import { usePoll } from "../../frontend/runtime/poll.js";
import { renderPage } from "../../frontend/runtime/render.js";

const page = (label: string): Page => ({
  component: "Show",
  props: { label, errors: {}, liaison: { locale: "en", baseUrl: "" } },
  url: "/show",
  version: "1",
  rescuedProps: [],
  rememberedState: {},
  flash: {},
});

describe("Vue server rendering", () => {
  it("keeps usePage scoped to its render across async setup", async () => {
    // SAFETY: Model the default SFC export returned by the Vite page glob.
    const view = defineComponent({
      async setup() {
        usePoll(1000, { only: ["label"] });
        const current = usePage<{ label: string }>();

        await Promise.resolve();

        return () => h("p", current.props.label);
      },
    }) as DefineComponent;

    const options = {
      createContext: () =>
        Promise.resolve({ routing: {}, defaultLocale: "en", trans: undefined }),
      pages: { Show: () => Promise.resolve(view) },
    };

    const before = router.activePolls;

    const [first, second] = await Promise.all([
      renderPage(options, page("One")),
      renderPage(options, page("Two")),
    ]);

    expect(router.activePolls).toBe(before);
    expect(first.body).toContain("<p>One</p>");
    expect(second.body).toContain("<p>Two</p>");
  });

  it("releases the queue when a page never finishes rendering", async ({
    onTestFinished,
  }) => {
    vi.useFakeTimers();
    onTestFinished(() => {
      vi.useRealTimers();
    });

    const { promise: never } = Promise.withResolvers<() => null>();

    // SAFETY: Model the default SFC exports returned by the Vite page glob.
    const stuck = defineComponent({ setup: () => never }) as DefineComponent;

    // SAFETY: See above.
    const show = defineComponent({
      setup: () => () => h("p", "Ready"),
    }) as DefineComponent;

    const options = {
      createContext: () =>
        Promise.resolve({ routing: {}, defaultLocale: "en", trans: undefined }),
      pages: {
        Stuck: () => Promise.resolve(stuck),
        Show: () => Promise.resolve(show),
      },
    };

    const failure = renderPage(options, {
      ...page("Stuck"),
      component: "Stuck",
    }).catch(String);

    const next = renderPage(options, page("Next"));
    await vi.advanceTimersByTimeAsync(5000);
    await expect(failure).resolves.toContain(
      "Stuck.vue did not finish rendering"
    );
    await expect(next).resolves.toMatchObject({
      body: expect.stringContaining("<p>Ready</p>"),
    });
  });
});
