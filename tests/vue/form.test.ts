/* oxlint-disable anti-slop/no-known-value-widening -- The test DOM allows a missing CSRF marker. */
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

let document: {
  baseURI: string;
  querySelector: () => { content: string };
};

describe("form lifecycle", () => {
  beforeEach(() => {
    vi.stubGlobal("window", { location: new URL("https://example.test/") });
    document = {
      baseURI: "https://example.test/",
      querySelector: () => ({ content: "liaison-csrf" }),
    };
    vi.stubGlobal("document", document);
    vi.stubGlobal("FileList", class FileList extends Array<File> {});
  });

  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  describe("bound Inertia form", () => {
    it("keeps the bound destination and rejects cross-origin URLs or missing CSRF tokens", () => {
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
          headers: { "X-CSRF-Token": "liaison-csrf" },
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

    it("sends a host session token on an instant visit", () => {
      document.querySelector = () => ({ content: "session-token" });
      const post = vi.spyOn(router, "post").mockImplementation(() => {});
      create().submit({ component: "Saved" });
      expect(post.mock.calls[0]?.[2]?.headers).toStrictEqual({
        "X-CSRF-Token": "session-token",
      });
    });
  });
});
