/* oxlint-disable vitest/max-expects -- Lifecycle races require asserting each observable state transition. */
import { http, HttpNetworkError, HttpResponseError } from "@inertiajs/core";
import type { HttpRequestConfig, HttpResponse } from "@inertiajs/core";
import { afterEach, describe, expect, it, vi } from "vitest";
import { createRenderer, createSSRApp, ref } from "vue";
import { renderToString } from "vue/server-renderer";

import { installLiaison } from "../../frontend/runtime/context.js";
import type { Endpoint } from "../../frontend/runtime/endpoint.js";
import { useMutation, useQuery } from "../../frontend/runtime/requests.js";

const endpoint: Endpoint<
  undefined,
  { q: string },
  undefined,
  { items: string[] } | null,
  "query",
  "get",
  false
> = {
  name: "search",
  method: "get",
  capability: "query",
  variables: [],
  localized: false,
  routes: {
    search: {
      tokens: [["text", "/search"]],
      defaults: {},
      hostTokens: [],
      schemes: [],
    },
  },
};

const mutation: Endpoint<
  undefined,
  undefined,
  { compact: boolean },
  { compact: boolean },
  "mutation",
  "patch",
  false
> = {
  ...endpoint,
  name: "save",
  method: "patch",
  capability: "mutation",
  routes: {
    save: {
      tokens: [["text", "/save"]],
      defaults: {},
      hostTokens: [],
      schemes: [],
    },
  },
};

const context = {
  trans: undefined,
  defaultLocale: "en",
  routing: { host: "example.test", scheme: "https" },
};

const renderer = createRenderer<object, object>({
  patchProp() {},
  insert() {},
  remove() {},
  createElement: () => ({}),
  createText: () => ({}),
  createComment: () => ({}),
  setText() {},
  setElementText() {},
  parentNode: () => null,
  nextSibling: () => null,
});

const mount = <T>(setup: () => T) => {
  let value!: T;

  const app = renderer.createApp({
    setup() {
      value = setup();

      return () => null;
    },
  });

  installLiaison(app, context);
  app.mount({});

  return { value, unmount: () => app.unmount() };
};

const response = (
  data:
    | { items: string[] }
    | { errors: Record<string, string | string[]> }
    | { compact: boolean }
    | null,
  status = 200
): HttpResponse => ({
  status,
  data: JSON.stringify(data),
  headers: {},
});

const controlled = () => {
  const requests: {
    config: HttpRequestConfig;
    resolve: (value: HttpResponse) => void;
    reject: (error: Error) => void;
  }[] = [];

  vi.spyOn(http, "getClient").mockReturnValue({
    request: (config) => {
      const { promise, resolve, reject } =
        Promise.withResolvers<HttpResponse>();

      requests.push({ config, resolve, reject });

      return promise;
    },
  });

  return requests;
};

describe("JSON bindings", () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  describe("reactive reads", () => {
    it("does not evaluate inputs or request data during SSR", async () => {
      const requests = controlled();
      const query = vi.fn<() => { q: string }>(() => ({ q: "server" }));

      const app = createSSRApp({
        setup() {
          useQuery(endpoint, { query });

          return () => null;
        },
      });

      installLiaison(app, context);
      await renderToString(app);
      expect(query).not.toHaveBeenCalled();
      expect(requests).toHaveLength(0);
    });

    it("checks enabled first, debounces starts, skips delay on refetch and reuses an in-flight read", async () => {
      vi.useFakeTimers();
      const requests = controlled();
      const enabled = ref(false);
      const term = ref("a");
      const query = vi.fn<() => { q: string }>(() => ({ q: term.value }));

      const { value, unmount } = mount(() =>
        useQuery(endpoint, { query, enabled, debounce: 250 })
      );

      expect(query).not.toHaveBeenCalled();
      enabled.value = true;
      expect(value.isLoading.value).toBeFalsy();
      await vi.advanceTimersByTimeAsync(249);
      expect(requests).toHaveLength(0);
      const first = value.refetch();
      expect(value.refetch()).toBe(first);
      expect(requests).toHaveLength(1);
      expect(requests[0].config.url).toBe("/search?q=a");
      expect(requests[0].config.data).toBeUndefined();
      expect(requests[0].config.headers).not.toHaveProperty("X-CSRF-Token");
      requests[0].resolve(response({ items: [] }));
      await expect(first).resolves.toStrictEqual({ items: [] });
      expect(value.data.value).toStrictEqual({ items: [] });
      unmount();
      expect(value.data.value).toBeUndefined();
    });

    it("invalidates ignored aborts immediately and cannot publish stale success, errors or finally state", async () => {
      vi.useFakeTimers();
      const requests = controlled();
      const term = ref("old");

      const { value, unmount } = mount(() =>
        useQuery(endpoint, { query: () => ({ q: term.value }), debounce: 250 })
      );

      const old = value.refetch();
      term.value = "new";
      expect(requests[0].config.signal?.aborted).toBeTruthy();
      expect(value.isLoading.value).toBeFalsy();
      const fresh = value.refetch();
      requests[0].resolve(response({ errors: { q: ["obsolete"] } }, 422));
      await expect(old).resolves.toBeUndefined();
      expect(value.errors.value).toStrictEqual({});
      expect(value.isLoading.value).toBeTruthy();
      requests[1].resolve(response(null));
      await expect(fresh).resolves.toBeNull();
      expect(value.data.value).toBeNull();
      const next = value.refetch();
      unmount();
      requests[2].resolve(response({ items: ["late"] }));
      await expect(next).resolves.toBeUndefined();
      expect(value.data.value).toBeUndefined();
      expect(value.isLoading.value).toBeFalsy();
    });

    it("discards late failures even when a query returns to the same URL", async () => {
      const requests = controlled();
      const term = ref("first");

      const { value, unmount } = mount(() =>
        useQuery(endpoint, { query: () => ({ q: term.value }) })
      );

      const first = value.refetch();
      term.value = "second";
      const second = value.refetch();
      term.value = "first";
      const current = value.refetch();
      requests[0].reject(new HttpNetworkError("Late failure"));
      requests[1].resolve(response({ items: ["stale"] }));
      await Promise.all([first, second]);

      expect(value.failure.value).toBeUndefined();
      expect(value.data.value).toBeUndefined();
      expect(value.refetch()).toBe(current);
      requests[2].resolve(response({ items: ["current"] }));
      await expect(current).resolves.toStrictEqual({ items: ["current"] });
      unmount();
      await expect(value.refetch()).resolves.toBeUndefined();
      expect(requests).toHaveLength(3);
    });

    it("normalizes resolved/thrown failures, clears when disabled and retries", async () => {
      const requests = controlled();
      const enabled = ref(true);

      const { value, unmount } = mount(() =>
        useQuery(endpoint, { query: { q: "x" }, enabled })
      );

      let pending = value.refetch();
      requests[0].reject(
        new HttpResponseError(
          "Invalid",
          response(
            { errors: { q: ["first", "second"], _form: "Check query" } },
            422
          )
        )
      );
      await pending;
      expect(value.errors.value).toStrictEqual({
        q: "first",
        _form: "Check query",
      });
      pending = value.refetch();
      requests[1].resolve({ status: 200, data: "not JSON", headers: {} });
      await pending;
      expect(value.failure.value).toStrictEqual({ status: 200 });
      pending = value.refetch();
      requests[2].resolve({ status: 204, data: "", headers: {} });
      await pending;
      expect(value.failure.value).toStrictEqual({ status: 204 });
      pending = value.refetch();
      requests[3].reject(new HttpNetworkError("Offline"));
      await pending;
      expect(value.failure.value).toStrictEqual({ status: null });
      enabled.value = false;
      expect(value.failure.value).toBeUndefined();
      await expect(value.refetch()).resolves.toBeUndefined();
      enabled.value = true;
      expect(requests).toHaveLength(5);
      requests[4].resolve(response({ items: ["retry"] }));
      await value.refetch();
      expect(value.data.value).toStrictEqual({ items: ["retry"] });
      unmount();
    });
  });

  describe("intentional writes", () => {
    it("refuses overlap, retains writes after unmount and cleans double-submit cookies", async () => {
      const requests = controlled();
      vi.stubGlobal("window", { location: new URL("https://example.test/") });

      const document = {
        baseURI: "https://example.test/",
        cookie: "",
        querySelector: () => ({
          content: "csrf-token",
          dataset: { doubleSubmit: "" },
        }),
      };

      vi.stubGlobal("document", document);
      const { value, unmount } = mount(() => useMutation(mutation));
      expect(requests).toHaveLength(0);
      const pending = value.mutate({ compact: true });
      await expect(value.mutate({ compact: false })).resolves.toBeUndefined();
      expect(requests).toHaveLength(1);
      expect(document.cookie).toContain("Max-Age=120");
      unmount();
      expect(requests[0].config.signal).toBeUndefined();
      requests[0].resolve(response({ compact: true }));
      await expect(pending).resolves.toStrictEqual({ compact: true });
      expect(document.cookie).toContain("Max-Age=0");
      expect(value.isLoading.value).toBeFalsy();
    });
  });
});
