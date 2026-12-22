import { router } from "@inertiajs/core";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createSSRApp, nextTick } from "vue";

import { installLiaison } from "../../frontend/runtime/context.js";
import type { Endpoint } from "../../frontend/runtime/endpoint.js";
import { useForm } from "../../frontend/runtime/form.js";

const endpoint: Endpoint<
  undefined,
  undefined,
  { name: string; note?: string },
  undefined,
  "form",
  "post",
  false
> = {
  name: "save",
  method: "post",
  capability: "form",
  variables: [],
  localized: false,
  routes: {
    save: {
      tokens: [["text", "/save"]],
      defaults: {},
      hostTokens: [],
      schemes: [],
    },
  },
};

const create = () => {
  const app = createSSRApp({});
  installLiaison(app, {
    trans: undefined,
    defaultLocale: "en",
    routing: {
      host: "example.test",
      scheme: "https",
    },
  });

  return app.runWithContext(() =>
    useForm(endpoint, { name: "initial", note: undefined })
  );
};

describe("form lifecycle", () => {
  beforeEach(() => {
    vi.stubGlobal("window", { location: new URL("https://example.test/") });
    vi.stubGlobal("FileList", class FileList extends Array<File> {});
  });

  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  describe("bound Inertia form", () => {
    it("keeps the bound destination", () => {
      const post = vi.spyOn(router, "post").mockImplementation(() => {});
      const form = create();

      const options = {
        preserveScroll: true,
        method: "delete",
        url: "/other",
        query: { extra: "no" },
      };

      form.submit(options);
      expect(post.mock.calls[0]?.[0]).toBe("/save");
      expect(post.mock.calls[0]?.[2]).not.toHaveProperty("method");
      expect(post.mock.calls[0]?.[2]).not.toHaveProperty("url");
    });

    it("edits seeded optional fields in original data and dirty tracking", async () => {
      const post = vi.spyOn(router, "post").mockImplementation(() => {});
      const form = create();
      form.note = "edited";
      await nextTick();
      expect(form.isDirty).toBeTruthy();
      expect(form.data()).toStrictEqual({ name: "initial", note: "edited" });
      form.submit({ preserveScroll: true });
      expect(post).toHaveBeenCalledWith(
        "/save",
        { name: "initial", note: "edited" },
        expect.objectContaining({ preserveScroll: true })
      );
      form.reset();
      expect(form.note).toBeUndefined();
    });

    it("submits transformed values and moves the defaults", async () => {
      const post = vi.spyOn(router, "post").mockImplementation(() => {});
      const form = create();
      form.name = " edited ";
      form.transform(({ name, note }) => ({ name: name.trim(), note }));
      form.submit();
      expect(post.mock.calls[0]?.[1]).toStrictEqual({
        name: "edited",
        note: undefined,
      });
      form.setError({ name: "Taken", _form: "Check the form" });
      expect(form.errors).toStrictEqual({
        name: "Taken",
        _form: "Check the form",
      });
      form.defaults("name", "saved");
      form.resetAndClearErrors();
      await nextTick();
      expect(form.name).toBe("saved");
      expect(form.hasErrors).toBeFalsy();
    });

    it("keeps failure separate and honors inline/global callback policy", () => {
      const post = vi.spyOn(router, "post").mockImplementation(() => {});
      const form = create();
      form.submit({ onNetworkError: () => false });
      const options = post.mock.calls[0]?.[2];
      expect(options?.onNetworkError?.(new Error("offline"))).toBeFalsy();
      expect(form.failure).toStrictEqual({ status: null });
      expect(form.errors).toStrictEqual({});
      form.submit();
      const nextOptions = post.mock.calls[1]?.[2];
      expect(
        nextOptions?.onHttpException?.({ status: 403, data: "", headers: {} })
      ).toBeUndefined();
      expect(form.failure).toStrictEqual({ status: 403 });
    });
  });
});
