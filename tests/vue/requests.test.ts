/* oxlint-disable vitest/max-expects -- Lifecycle races require asserting each observable state transition. */
import { setImmediate } from "node:timers/promises";

import { http, HttpNetworkError, HttpResponseError } from "@inertiajs/core";
import type { HttpRequestConfig, HttpResponse } from "@inertiajs/core";
import { afterEach, describe, expect, it, vi } from "vitest";
import { createRenderer, createSSRApp, nextTick, ref } from "vue";
import { renderToString } from "vue/server-renderer";

import { installLiaison } from "../../frontend/runtime/context.js";
import type { Endpoint } from "../../frontend/runtime/endpoint.js";
import { useMutation, useQuery } from "../../frontend/runtime/requests.js";
import { bindAction } from "../../frontend/runtime/routing.js";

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

const search = bindAction(endpoint, () => context);
const update = bindAction(mutation, () => context);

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

// Let a settled request run through its promise chain.
const flush = () => setImmediate();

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
  });

  describe("reactive reads", () => {
    it("does not evaluate inputs or request data during SSR", async () => {
      const requests = controlled();
      const query = vi.fn<() => { q: string }>(() => ({ q: "server" }));

      const app = createSSRApp({
        setup() {
          useQuery(() => search({ query: query() }));

          return () => null;
        },
      });

      installLiaison(app, context);
      await renderToString(app);
      expect(query).not.toHaveBeenCalled();
      expect(requests).toHaveLength(0);
    });

    it("checks enabled first, counts the debounce as loading and reuses an in-flight read", async () => {
      vi.useFakeTimers();
      const requests = controlled();
      const enabled = ref(false);
      const query = vi.fn<() => { q: string }>(() => ({ q: "a" }));

      const { value } = mount(() =>
        useQuery(() => search({ query: query() }), { enabled, debounce: 250 })
      );

      expect(query).not.toHaveBeenCalled();
      expect(value.isLoading.value).toBeFalsy();
      enabled.value = true;
      await vi.advanceTimersByTimeAsync(249);
      expect(value.isLoading.value).toBeTruthy();
      expect(requests).toHaveLength(0);
      const first = value.refetch();
      expect(value.refetch()).toBe(first);
      expect(requests).toHaveLength(1);
      expect(requests[0].config.url).toBe("/search?q=a");
      expect(requests[0].config.data).toBeUndefined();
      requests[0].resolve(response({ items: [] }));
      await expect(first).resolves.toStrictEqual({
        ok: true,
        data: { items: [] },
      });
      expect(value.data.value).toStrictEqual({ items: [] });
      expect(value.isLoading.value).toBeFalsy();
    });

    it("sends one request when several inputs change together", async () => {
      const requests = controlled();
      const term = ref("a");
      const enabled = ref(false);

      mount(() =>
        useQuery(() => search({ query: { q: term.value } }), { enabled })
      );
      enabled.value = true;
      term.value = "ab";
      term.value = "abc";
      await nextTick();
      expect(requests.map(({ config }) => config.url)).toStrictEqual([
        "/search?q=abc",
      ]);
    });

    it("keeps the previous result until the next one arrives, then clears it when disabled", async () => {
      const requests = controlled();
      const term = ref("old");

      const { value } = mount(() =>
        useQuery(() => search({ query: { q: term.value } }), {
          enabled: () => term.value !== "",
        })
      );

      requests[0].resolve(response({ items: ["old"] }));
      await flush();
      term.value = "new";
      await nextTick();
      expect(value.isLoading.value).toBeTruthy();
      expect(value.data.value).toStrictEqual({ items: ["old"] });
      requests[1].resolve(response({ errors: { q: ["Too short"] } }, 422));
      await flush();
      expect(value.data.value).toBeUndefined();
      expect(value.errors.value).toStrictEqual({ q: "Too short" });
      term.value = "";
      await nextTick();
      expect(value.errors.value).toStrictEqual({});
      expect(value.isLoading.value).toBeFalsy();
      await expect(value.refetch()).resolves.toStrictEqual({ ok: false });
      expect(requests).toHaveLength(2);
    });

    it("ignores every late answer, even when a query returns to the same URL", async () => {
      const requests = controlled();
      const term = ref("first");

      const { value, unmount } = mount(() =>
        useQuery(() => search({ query: { q: term.value } }))
      );

      const first = value.refetch();
      term.value = "second";
      await nextTick();
      expect(requests[0].config.signal?.aborted).toBeTruthy();
      term.value = "first";
      await nextTick();
      requests[0].reject(new HttpNetworkError("Late failure"));
      requests[1].resolve(response({ items: ["stale"] }));
      await expect(first).resolves.toStrictEqual({ ok: false });
      await flush();
      expect(value.failure.value).toBeUndefined();
      expect(value.data.value).toBeUndefined();
      expect(value.isLoading.value).toBeTruthy();
      requests[2].resolve(response({ items: ["current"] }));
      await flush();
      expect(value.data.value).toStrictEqual({ items: ["current"] });
      const last = value.refetch();
      unmount();
      requests[3].resolve(response({ items: ["late"] }));
      await expect(last).resolves.toStrictEqual({ ok: false });
      expect(value.data.value).toStrictEqual({ items: ["current"] });
      expect(value.isLoading.value).toBeFalsy();
    });

    it("separates field errors, HTTP failures and empty results", async () => {
      const requests = controlled();

      const { value } = mount(() => useQuery(search({ query: { q: "x" } })));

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
      expect(value.errors.value).toStrictEqual({});
      pending = value.refetch();
      requests[2].reject(new HttpNetworkError("Offline"));
      await pending;
      expect(value.failure.value).toStrictEqual({ status: null });
      pending = value.refetch();
      requests[3].resolve({ status: 204, data: "", headers: {} });
      await expect(pending).resolves.toStrictEqual({ ok: true, data: null });
      expect(value.failure.value).toBeUndefined();
    });
  });

  describe("intentional writes", () => {
    it("refuses overlap and retains writes after unmount", async () => {
      const requests = controlled();
      const { value, unmount } = mount(() => useMutation(update()));
      expect(requests).toHaveLength(0);
      const pending = value.mutate({ compact: true });
      await expect(value.mutate({ compact: false })).resolves.toStrictEqual({
        ok: false,
      });
      expect(requests).toHaveLength(1);
      unmount();
      expect(requests[0].config.signal).toBeUndefined();
      requests[0].resolve(response({ compact: true }));
      await expect(pending).resolves.toStrictEqual({
        ok: true,
        data: { compact: true },
      });
      expect(value.isLoading.value).toBeFalsy();
    });
  });
});
