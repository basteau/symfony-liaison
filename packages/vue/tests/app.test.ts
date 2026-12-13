import { describe, expect, it, vi } from "vitest";
import { createSSRApp, defineComponent } from "vue";
import type { DefineComponent } from "vue";

import { preparePage } from "../src/app.js";
import type { LiaisonOptions } from "../src/app.js";
import { useLiaison } from "../src/context.js";

// SAFETY: Model the default SFC export returned by Vite's typed glob.
const pageComponent = () => defineComponent({}) as DefineComponent;

describe("Liaison startup", () => {
  it("loads only the first page, then resolves other pages on demand", async () => {
    const about = pageComponent();
    const show = pageComponent();

    const loadAbout = vi
      .fn<() => Promise<typeof about>>()
      .mockResolvedValue(about);

    const loadShow = vi
      .fn<() => Promise<typeof show>>()
      .mockResolvedValue(show);

    const options: LiaisonOptions = {
      pages: {
        "./pages/About.vue": loadAbout,
        "./pages/Projects/Show.vue": loadShow,
      },
      createContext: ({ locale, baseUrl }) =>
        Promise.resolve({
          path: () => baseUrl,
          trans: () => locale,
        }),
    };

    const page = await preparePage(options, {
      component: "About",
      props: { errors: {}, liaison: { locale: "fr", baseUrl: "/portal" } },
    });

    const app = createSSRApp({});
    page.install(app);

    const context = app.runWithContext(() =>
      useLiaison<{ trans: () => string }>()
    );

    expect(context.trans()).toBe("fr");
    await expect(page.resolve("About")).resolves.toBe(about);
    expect(loadAbout).toHaveBeenCalledOnce();
    expect(loadShow).not.toHaveBeenCalled();
    await expect(page.resolve("Projects/Show")).resolves.toBe(show);
  });
});
