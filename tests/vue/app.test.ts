import { describe, expect, it, vi } from "vitest";
import { createSSRApp, defineComponent } from "vue";
import type { DefineComponent } from "vue";

import { preparePage } from "../../liaison/frontend/runtime/app.js";
import type { LiaisonOptions } from "../../liaison/frontend/runtime/app.js";
import { readContext } from "../../liaison/frontend/runtime/context.js";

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
        About: loadAbout,
        "Projects/Show": loadShow,
      },
      createContext: ({ locale, baseUrl }) =>
        Promise.resolve({
          routing: { baseUrl },
          defaultLocale: locale,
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
      readContext<{ trans: () => string }>()
    );

    expect(context.trans()).toBe("fr");
    await expect(page.resolve("About")).resolves.toBe(about);
    expect(loadAbout).toHaveBeenCalledOnce();
    expect(loadShow).not.toHaveBeenCalled();
    await expect(page.resolve("Projects/Show")).resolves.toBe(show);
  });
});

describe("page prop diagnostics", () => {
  it("explains mismatched and deferred props without showing values", async ({
    onTestFinished,
  }) => {
    const warn = vi.spyOn(console, "warn").mockReturnValue(undefined);

    onTestFinished(() => warn.mockRestore());

    const component = defineComponent({
      props: {
        project: { type: Object, required: true },
        activity: { type: Object, default: undefined },
      },
    });

    const page = await preparePage(
      {
        pages: {
          "Projects/Show": () => Promise.resolve(component),
        },
        createContext: () =>
          Promise.resolve({
            routing: {},
            defaultLocale: "en",
            trans: undefined,
          }),
      },
      { component: "Projects/Show", props: { errors: {} } }
    );

    await page.resolve("Projects/Show", {
      props: { errors: {}, viewer: "member", projet: "private" },
      sharedProps: ["errors", "viewer"],
    });
    expect(warn).toHaveBeenCalledWith(
      expect.stringContaining('Projects/Show.vue requires the prop "project"')
    );
    expect(warn).toHaveBeenCalledWith(expect.stringContaining("sent projet."));
    expect(warn).not.toHaveBeenCalledWith(expect.stringContaining("private"));

    await page.resolve("Projects/Show", {
      props: { errors: {} },
      deferredProps: { default: ["project"] },
    });
    expect(warn).toHaveBeenCalledWith(expect.stringContaining("project?"));

    warn.mockClear();
    await page.resolve("Projects/Show", {
      props: { errors: {}, project: {} },
      deferredProps: { default: ["activity"] },
    });
    expect(warn).not.toHaveBeenCalled();
  });
});
