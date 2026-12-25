import type { Page } from "@inertiajs/core";
import { afterEach, describe, expect, it, vi } from "vitest";

import { getContext, setContext } from "../../frontend/runtime/context.js";
import { createLiaison } from "../../frontend/runtime/start.js";

const page = (values: Partial<Page> = {}): Page => ({
  component: "About",
  props: { errors: {}, liaison: { locale: "fr", baseUrl: "/portal" } },
  url: "/about",
  version: "1",
  rescuedProps: [],
  rememberedState: {},
  flash: {},
  ...values,
});

describe("page resolution", () => {
  afterEach(() => setContext(undefined));

  it("loads one page at a time and starts the request context once", async () => {
    const about = { name: "About" };
    const show = { name: "Show" };
    const loadAbout = vi.fn<() => Promise<object>>().mockResolvedValue(about);
    const loadShow = vi.fn<() => Promise<object>>().mockResolvedValue(show);

    const createTrans = vi.fn<
      (locale: string) => Promise<(id: string) => string>
    >((locale) => Promise.resolve((id) => `${locale}:${id}`));

    const { resolve } = createLiaison({
      pages: { About: loadAbout, "Projects/Show": loadShow },
      defaultLocale: "en",
      createTrans,
    });

    await expect(resolve("About", page())).resolves.toBe(about);
    expect(loadShow).not.toHaveBeenCalled();
    expect(getContext().trans?.("save")).toBe("fr:save");

    await expect(resolve("Projects/Show", page())).resolves.toBe(show);
    expect(createTrans).toHaveBeenCalledOnce();
  });

  it("names a missing page and where to look for it", async () => {
    const { resolve } = createLiaison({ pages: {}, defaultLocale: "en" });

    await expect(resolve("toString", page())).rejects.toThrow(
      "Cannot find page toString. Run liaison:generate and check liaison.page_dirs"
    );
  });

  it("reports deferred props that failed on the server", async ({
    onTestFinished,
  }) => {
    const warn = vi.spyOn(console, "warn").mockReturnValue(undefined);
    onTestFinished(() => warn.mockRestore());

    const { resolve } = createLiaison({
      pages: { About: () => Promise.resolve({}) },
      defaultLocale: "en",
    });

    await resolve("About", page());
    expect(warn).not.toHaveBeenCalled();
    await resolve("About", page({ rescuedProps: ["activity"] }));
    expect(warn).toHaveBeenCalledExactlyOnceWith(
      expect.stringContaining('deferred prop "activity" of About failed')
    );
  });
});
