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

  it("limits outstanding work and skips expired pages before loading them", async ({
    onTestFinished,
  }) => {
    vi.useFakeTimers();
    onTestFinished(() => {
      vi.useRealTimers();
    });
    const gate = Promise.withResolvers<DefineComponent>();
    const load = vi.fn<() => Promise<DefineComponent>>(() => gate.promise);

    const options = {
      createContext: () =>
        Promise.resolve({ routing: {}, defaultLocale: "en", trans: undefined }),
      pages: { Show: load },
    };

    const first = renderPage(options, page("First"));

    const queued = Array.from({ length: 15 }, () =>
      expect(
        renderPage(options, page("Queued"), Date.now() + 20)
      ).rejects.toThrow("expired in the render queue")
    );

    await expect(renderPage(options, page("Overflow"))).rejects.toThrow(
      "queue full"
    );
    await vi.advanceTimersByTimeAsync(20);
    gate.resolve(defineComponent({ render: () => h("p", "Ready") }));
    await first;
    await Promise.all(queued);
    expect(load).toHaveBeenCalledOnce();
  });

  it("rejects queued renders until timed-out setup actually settles", async ({
    onTestFinished,
  }) => {
    vi.useFakeTimers();
    onTestFinished(() => {
      vi.useRealTimers();
    });

    const gate = Promise.withResolvers<null>();
    const observed = vi.fn<(label: string) => void>();

    // SAFETY: Model the default SFC exports returned by the Vite page glob.
    const stuck = defineComponent({
      async setup() {
        const current = usePage<{ label: string }>();
        await gate.promise;
        observed(current.props.label);

        return () => null;
      },
    }) as DefineComponent;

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

    const next = renderPage(options, page("Next")).catch(String);
    await vi.advanceTimersByTimeAsync(1000);
    await expect(failure).resolves.toContain(
      "Stuck.vue did not finish rendering"
    );
    await expect(next).resolves.toContain("previous render");
    // The server stays up even when setup takes much longer than the HTTP request.
    await vi.advanceTimersByTimeAsync(60_000);
    await expect(renderPage(options, page("Later"))).rejects.toThrow(
      "previous render"
    );

    gate.resolve(null);
    await vi.advanceTimersByTimeAsync(0);
    expect(observed).toHaveBeenCalledWith("Stuck");
    await expect(renderPage(options, page("Recovered"))).resolves.toMatchObject(
      {
        body: expect.stringContaining("<p>Ready</p>"),
      }
    );
  });
});
