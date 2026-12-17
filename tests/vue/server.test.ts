import type { Page } from "@inertiajs/core";
import { router, usePage } from "@inertiajs/vue3";
import { describe, expect, it } from "vitest";
import { defineComponent, h } from "vue";
import type { DefineComponent } from "vue";

import { usePoll } from "../../liaison/frontend/runtime/poll.js";
import { renderPage } from "../../liaison/frontend/runtime/render.js";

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
});
