/* oxlint-disable anti-slop/no-known-value-widening -- The mutable test DOM deliberately supports both CSRF configurations. */
import { router } from "@inertiajs/core";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createSSRApp, nextTick } from "vue";

import { installLiaison } from "../../liaison/frontend/runtime/context.js";
import type { Endpoint } from "../../liaison/frontend/runtime/endpoint.js";
import { useForm } from "../../liaison/frontend/runtime/form.js";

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

let document: {
  baseURI: string;
  cookie: string;
  querySelector: () => { content: string; dataset?: { doubleSubmit: string } };
};

describe("form lifecycle", () => {
  beforeEach(() => {
    vi.stubGlobal("window", { location: new URL("https://example.test/") });
    document = {
      baseURI: "https://example.test/",
      cookie: "",
      querySelector: () => ({ content: "csrf-token" }),
    };
    vi.stubGlobal("document", document);
    vi.stubGlobal("FileList", class FileList extends Array<File> {});
  });

  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  describe("bound Inertia form", () => {
    it("keeps the bound destination and rejects missing or cross-origin write proof", () => {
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
      document.baseURI = "https://other.example.test/";
      expect(() => form.submit()).toThrow("same-origin");
      document.baseURI = "https://example.test/";
      document.querySelector = () => ({ content: "" });
      expect(() => form.submit()).toThrow("liaison-csrf");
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
        expect.objectContaining({
          preserveScroll: true,
          headers: { "X-CSRF-Token": "csrf-token" },
        })
      );
      form.reset();
      expect(form.note).toBeUndefined();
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

    it("cleans double-submit proof after veto, synchronous exceptions and cancellation", () => {
      document.querySelector = () => ({
        content: "csrf-token",
        dataset: { doubleSubmit: "" },
      });
      const post = vi.spyOn(router, "post").mockImplementation(() => {});
      const form = create();
      form.submit({ onBefore: () => false });
      expect(document.cookie).toContain("Max-Age=0");
      post.mockImplementation(() => {
        throw new Error("programming error");
      });
      expect(() => form.submit()).toThrow("programming error");
      expect(document.cookie).toContain("Max-Age=0");
      post.mockImplementation((_url, _data, options) => {
        options?.onStart?.(expect.anything());
        expect(document.cookie).toContain("Max-Age=120");
        options?.onCancel?.();
      });
      form.submit();
      expect(document.cookie).toContain("Max-Age=0");
    });
  });
});
