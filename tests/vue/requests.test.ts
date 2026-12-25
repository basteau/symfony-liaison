import { setImmediate } from "node:timers/promises";

import { http, HttpNetworkError, HttpResponseError } from "@inertiajs/core";
import type { HttpClient } from "@inertiajs/core";
import * as pinia from "@pinia/colada";
import * as tan from "@tanstack/vue-query";
import { createPinia } from "pinia";
import { afterEach, describe, expect, it, vi } from "vitest";
import { createApp, createSSRApp, effectScope, ref } from "vue";
import type { App, Ref } from "vue";
import { renderToString } from "vue/server-renderer";

import * as colada from "../../frontend/runtime/colada.js";
import type { Endpoint, Target } from "../../frontend/runtime/endpoint.js";
import { isValidationError, request } from "../../frontend/runtime/json.js";
import { createRouter } from "../../frontend/runtime/routing.js";
import * as tanstack from "../../frontend/runtime/tanstack.js";

const endpoint: Endpoint<
  undefined,
  { q: string },
  undefined,
  { items: string[] },
  "query",
  "get",
  false
> = {
  name: "search",
  method: "get",
  kind: "query",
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

const { route } = createRouter(() => ({
  defaultLocale: "en",
  routing: { baseUrl: "/app", parameters: { _locale: "fr" } },
}));

const read = (q: string) => route(endpoint, { query: { q } });

const write = <Body, Result>(): Target<
  Endpoint<undefined, undefined, Body, Result, "mutation", "patch">
> => ({
  url: "/save",
  locale: "fr",
  method: "patch",
  endpoint: {
    variables: [],
    localized: false,
    routes: {},
    name: "save",
    method: "patch",
    kind: "mutation",
  },
});

const save = write<{ compact: boolean }, { compact: boolean }>();

const response = (data: string, status = 200) => ({
  data,
  status,
  headers: {},
});

const browser = () => {
  vi.stubGlobal("document", { baseURI: "https://example.test/" });
  vi.stubGlobal("window", {
    location: new URL("https://example.test/"),
    addEventListener: vi.fn<() => void>(),
    removeEventListener: vi.fn<() => void>(),
  });

  const send = vi
    .fn<HttpClient["request"]>()
    .mockImplementation(({ url, data }) =>
      Promise.resolve(response(JSON.stringify(data ?? { items: [url] })))
    );

  vi.spyOn(http, "getClient").mockReturnValue({ request: send });

  return send;
};

const reset = () => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
};

describe("JSON requests", () => {
  afterEach(reset);

  it("narrows mapped errors only for the matching endpoint", async () => {
    const send = browser();
    send.mockRejectedValueOnce(
      new HttpResponseError(
        "Invalid",
        response('{"errors":{"q":["first","second"]}}', 422)
      )
    );
    const target = read("x");
    const error = await request(target).catch((error_: Error) => error_);
    expect(isValidationError(error, target)).toBeTruthy();
    expect(isValidationError(error, save)).toBeFalsy();
    expect(error).toMatchObject({ errors: { q: "first" }, status: 422 });
  });

  it("distinguishes indexed validation messages from malformed 422 responses", async () => {
    browser()
      .mockResolvedValueOnce(
        response('{"errors":{"0":["Invalid"],"1":["Missing"]}}', 422)
      )
      .mockResolvedValueOnce(response('{"errors":{}}', 422))
      .mockResolvedValueOnce(response('{"errors":{"q":["Invalid",42]}}', 422));
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "validation",
      errors: { 0: "Invalid", 1: "Missing" },
    });
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "http",
    });
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "http",
    });
  });

  it("rejects errors instead of caching them as data", async () => {
    browser()
      .mockResolvedValueOnce(response("missing", 404))
      .mockResolvedValueOnce(response("html"))
      .mockRejectedValueOnce(new HttpNetworkError("offline"));
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "http",
      status: 404,
    });
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "protocol",
      status: 200,
    });
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "network",
      status: null,
    });
  });

  it("keeps independent writes, empty lists and absent bodies distinct", async () => {
    const send = browser().mockResolvedValueOnce(response("", 204));
    const pending = request(write<undefined, null>());
    const list = request(write<string[], string[]>(), []);
    await expect(pending).resolves.toBeNull();
    await expect(list).resolves.toStrictEqual([]);
    expect(send.mock.calls.map(([config]) => config.data)).toStrictEqual([
      undefined,
      [],
    ]);
  });

  it("rejects a late answer after cancellation", async () => {
    const send = browser();
    const controller = new AbortController();
    const pending = request(read("a"), { signal: controller.signal });
    controller.abort();
    await expect(pending).rejects.toMatchObject({ category: "cancelled" });
    expect(send.mock.calls[0][0].signal).toBe(controller.signal);
  });

  it("scopes the key to route, locale and resolved URL without the fragment", () => {
    const target = route(endpoint, { query: { q: "a" }, fragment: "top" });
    expect(colada.query(target).key).toStrictEqual([
      "liaison",
      "search",
      "fr",
      "/app/search?q=a",
    ]);
    expect(tanstack.query(target).queryKey).toStrictEqual(
      colada.query(read("a")).key
    );
  });
});

const integrations = [
  {
    name: "tanstack",
    install: (app: App) => app.use(tan.VueQueryPlugin),
    useSearch: (term: Ref<string>) =>
      tan.useQuery(() => ({
        ...tanstack.query(read(term.value)),
        staleTime: 30_000,
      })),
    useSave: () => {
      const client = tan.useQueryClient();

      return tan.useMutation({
        ...tanstack.mutation(save),
        onSuccess: () =>
          client.invalidateQueries({
            queryKey: tanstack.queryPrefix(endpoint),
          }),
      });
    },
  },
  {
    name: "colada",
    install: (app: App) => app.use(createPinia()).use(pinia.PiniaColada),
    useSearch: (term: Ref<string>) =>
      pinia.useQuery(() => ({
        ...colada.query(read(term.value)),
        staleTime: 30_000,
      })),
    useSave: () => {
      const cache = pinia.useQueryCache();

      return pinia.useMutation({
        ...colada.mutation(save),
        onSuccess: () =>
          cache.invalidateQueries({ key: colada.queryPrefix(endpoint) }),
      });
    },
  },
];

describe.each(integrations)("$name", ({ install, useSearch, useSave }) => {
  afterEach(reset);

  it("shares reads within one app and invalidates only after a successful write", async () => {
    const send = browser();
    const term = ref("a");
    const scope = effectScope();

    const mount = () =>
      install(createApp({})).runWithContext(() =>
        scope.run(() => {
          useSearch(term);
          useSearch(term);

          return useSave();
        })
      );

    const command = mount();
    await setImmediate();
    term.value = "b";
    await setImmediate();
    term.value = "a";
    await setImmediate();
    expect(send.mock.calls.map(([config]) => config)).toMatchObject([
      { url: "/app/search?q=a", signal: expect.any(AbortSignal) },
      { url: "/app/search?q=b", signal: expect.any(AbortSignal) },
    ]);
    send.mockResolvedValueOnce(response("{}", 403));
    await expect(command?.mutateAsync({ compact: true })).rejects.toMatchObject(
      { status: 403 }
    );
    expect(send).toHaveBeenCalledTimes(3);
    await command?.mutateAsync({ compact: true });
    await setImmediate();
    expect(send).toHaveBeenCalledTimes(5);
    mount();
    await setImmediate();
    expect(send).toHaveBeenCalledTimes(6);
    scope.stop();
  });

  it("keeps SSR disabled and blocks manual server requests", async () => {
    const client = vi.spyOn(http, "getClient");
    expect(tanstack.query(read("server")).enabled).toBeFalsy();
    expect(colada.query(read("server")).enabled).toBeFalsy();

    const app = install(
      createSSRApp({
        setup() {
          useSearch(ref("server"));

          return () => null;
        },
      })
    );

    await renderToString(app);
    await expect(request(read("a"))).rejects.toMatchObject({
      category: "protocol",
    });
    expect(client).not.toHaveBeenCalled();
  });
});
