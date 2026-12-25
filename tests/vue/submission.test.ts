/* oxlint-disable vitest/max-expects -- These tests exercise real Inertia visits over HTTP, including redirect and cancellation races. */
/* oxlint-disable eslint/no-await-in-loop, promise/prefer-await-to-callbacks, unicorn/consistent-function-scoping, anti-slop/no-runtime-typeof -- Sequential visits and bounded event-loop draining are intentional; browser callbacks and compile-only closures model their native contracts. */
import { once } from "node:events";
import { createServer } from "node:http";
import type { ServerResponse } from "node:http";
import { setImmediate } from "node:timers/promises";
import { promisify } from "node:util";

import {
  http,
  HttpCancelledError,
  HttpNetworkError,
  HttpResponseError,
  router,
} from "@inertiajs/core";
import type { HttpResponse, Page } from "@inertiajs/core";
import {
  afterAll,
  afterEach,
  beforeAll,
  beforeEach,
  describe,
  expect,
  it,
  vi,
} from "vitest";
import { effectScope, ref, createSSRApp, watch } from "vue";
import { renderToString } from "vue/server-renderer";

import { useRenameDraft } from "../../fixtures/app/tests/browser/formisch.js";
import { signWrites } from "../../frontend/runtime/csrf.js";
import type { Endpoint, Target } from "../../frontend/runtime/endpoint.js";
import { useSubmission } from "../../frontend/runtime/submission.js";

// Minimal browser platform, installed before Inertia's import-time browser detection.
// Navigation, response parsing, error bag selection and all visit callbacks are real Inertia.
const browser = vi.hoisted(() => {
  const document = Object.assign(new EventTarget(), {
    baseURI: "http://example.test/",
    querySelectorAll: () => [],
    querySelector: () => ({ content: "csrf-marker" }),
    createElement: () => ({ content: {}, style: {} }),
  });

  const storage = new Map<string, string>();

  const window = Object.assign(new EventTarget(), {
    location: new URL("http://example.test/edit"),
    navigator: { userAgent: "vitest" },
    performance: { getEntriesByType: () => [] },
    sessionStorage: {
      getItem: (key: string) => storage.get(key) ?? null,
      setItem: (key: string, value: string) => storage.set(key, value),
      removeItem: (key: string) => storage.delete(key),
    },
    history: {
      // SAFETY: This starts empty; real Inertia populates the page through the history methods below.
      state: null as { page?: Page } | null,
      pushState(state: { page?: Page } | null, _title: string, url: string) {
        this.state = state;
        window.location = new URL(url, window.location);
      },
      replaceState(
        state: { page?: Page } | null,
        _title: string,
        url?: string
      ) {
        this.state = state;

        if (url) {
          window.location = new URL(url, window.location);
        }
      },
    },
    scrollTo() {},
    requestAnimationFrame(callback: () => void) {
      callback();

      return 0;
    },
  });

  vi.stubGlobal("window", window);
  vi.stubGlobal("document", document);
  vi.stubGlobal("FileList", class FileList extends Array<File> {});

  return { window, document };
});

const endpoint: Endpoint<
  undefined,
  undefined,
  { name: string; cover?: File | null; members?: { email: string }[] },
  undefined,
  "redirect",
  "post",
  false
> = {
  name: "save",
  method: "post",
  kind: "redirect",
  variables: [],
  localized: false,
  routes: {},
};

const target = (url = "/save"): Target<typeof endpoint> => ({
  url,
  locale: "en",
  method: "post",
  endpoint,
});

const mutation = <Body = { name: string }, Result = { id: number }>(
  url: string
): Target<
  Endpoint<undefined, undefined, Body, Result, "mutation", "post", false>
> => ({
  ...target(url),
  endpoint: { ...endpoint, kind: "mutation", __types: undefined },
});

const page = (
  errors: Record<string, string | Record<string, string>> = {}
): Page => ({
  component: "Edit",
  // SAFETY: Inertia's Errors & ErrorBag intersection cannot express its actual scoped-bag wire shape.
  props: { errors: errors as Page["props"]["errors"] },
  url: "/edit",
  version: "test",
  clearHistory: false,
  encryptHistory: false,
  rescuedProps: [],
  flash: {},
  rememberedState: {},
});

const requests: {
  method: string;
  url: string;
  headers: Record<string, string | string[] | undefined>;
  body: string;
}[] = [];

const held: ServerResponse[] = [];

const server = createServer(async (request, response) => {
  const chunks: Buffer[] = [];

  for await (const chunk of request) {
    chunks.push(Buffer.from(chunk));
  }

  const url = new URL(request.url ?? "/", "http://localhost");
  requests.push({
    method: request.method ?? "GET",
    url: request.url ?? "/",
    headers: request.headers,
    body: Buffer.concat(chunks).toString(),
  });

  if (url.pathname === "/slow") {
    held.push(response);

    return;
  }

  if (url.pathname === "/network") {
    request.socket.destroy();

    return;
  }

  if (url.pathname === "/http") {
    response.writeHead(403, { "X-Denial": "permission" });
    response.end("Forbidden");

    return;
  }

  if (url.pathname === "/protocol") {
    response.end('{"not":"an inertia page"}');

    return;
  }

  if (url.pathname === "/command") {
    response.writeHead(204);
    response.end();

    return;
  }

  if (url.pathname === "/json") {
    response.writeHead(200, { "Content-Type": "application/json" });
    response.end(JSON.stringify({ id: 42 }));

    return;
  }

  if (request.method !== "GET") {
    response.writeHead(303, {
      Location: `/edit?bag=${["/invalid", "/projects/42/rename"].includes(url.pathname) ? request.headers["x-inertia-error-bag"] : ""}`,
    });
    response.end();

    return;
  }

  const bag = url.searchParams.get("bag");
  response.writeHead(200, {
    "X-Inertia": "true",
    "Content-Type": "application/json",
  });
  response.end(
    JSON.stringify(
      page(
        bag
          ? {
              [bag]: {
                name: "Taken",
                "members.0.email": "Invalid",
                _form: "Check form",
              },
            }
          : {}
      )
    )
  );
});

// A real fetch HTTP client substitutes for browser XHR, not for the Inertia router.
// fetch performs the server's actual POST -> 303 -> GET redirect.
const originalClient = http.getClient();
let unsign: () => void;
let origin: string;
const flush = () => setImmediate();

const until = async (condition: () => boolean) => {
  for (let attempt = 0; attempt < 500 && !condition(); attempt += 1) {
    await flush();
  }

  expect(condition()).toBeTruthy();
};

describe("headless form submission using real Inertia", () => {
  beforeAll(async () => {
    server.listen(0, "127.0.0.1");
    await once(server, "listening");
    const address = server.address();

    if (!address || typeof address === "string") {
      throw new Error("No HTTP address");
    }

    origin = `http://127.0.0.1:${address.port}`;
    browser.window.location = new URL(`${origin}/edit`);
    browser.document.baseURI = `${origin}/`;
    unsign = signWrites();
    http.setClient({
      async request(input) {
        const config = await http.processRequest(input);

        try {
          const headers = Object.fromEntries(
            Object.entries(config.headers ?? {}).map(([key, value]) => [
              key,
              String(value),
            ])
          );

          let body: string | FormData | undefined;

          if (config.data instanceof FormData) {
            body = config.data;
          } else {
            body = JSON.stringify(config.data);
            headers["Content-Type"] = "application/json";
          }

          if (config.method === "get") {
            body = undefined;
          }

          const response = await fetch(config.url, {
            method: config.method,
            headers,
            body,
            signal: config.signal,
          });

          const result: HttpResponse = {
            status: response.status,
            data: await response.text(),
            headers: Object.fromEntries(response.headers),
          };

          if (response.status >= 400) {
            throw new HttpResponseError("HTTP failure", result);
          }

          return await http.processResponse(result);
        } catch (error) {
          if (config.signal?.aborted) {
            throw new HttpCancelledError();
          }

          if (error instanceof HttpResponseError) {
            throw error;
          }

          throw new HttpNetworkError("Network failure");
        }
      },
    });
    router.init({
      initialPage: page(),
      resolveComponent: () => Promise.resolve({}),
      swapComponent: () => Promise.resolve(),
    });
    await flush();
  });

  beforeEach(() => {
    requests.length = 0;
  });

  afterEach(async () => {
    router.cancelAll();

    for (const response of held.splice(0)) {
      response.end();
    }

    await flush();
  });

  afterAll(async () => {
    unsign();
    http.setClient(originalClient);
    server.closeAllConnections();
    await promisify(server.close.bind(server))();
    vi.unstubAllGlobals();
  });

  it("awaits redirects and preserves the installed CSRF/page hook", async () => {
    const submission = useSubmission(target());

    const pending = submission.send({ name: "Valid" }, { replace: true });

    expect(submission.processing).toBeTruthy();
    await expect(pending).resolves.toStrictEqual({ kind: "success" });
    expect(requests.map(({ method }) => method)).toStrictEqual(["POST", "GET"]);
    expect(requests[0].headers).toMatchObject({
      "x-csrf-token": "csrf-marker",
      "x-liaison-page": "/edit",
      "x-inertia": "true",
    });
    expect(JSON.parse(requests[0].body)).toStrictEqual({ name: "Valid" });
    expect(submission.processing).toBeFalsy();
    expect(submission.failure).toBeUndefined();
    expect(submission).not.toHaveProperty("errors");
    expect(submission).not.toHaveProperty("data");
  });

  it("sends signed JSON without a visit and omits the body for commands", async () => {
    const submission = useSubmission(mutation(`${origin}/json`));
    await expect(submission.send({ name: "Oak" })).resolves.toStrictEqual({
      kind: "success",
      data: { id: 42 },
    });
    expect(requests[0].headers).toMatchObject({
      "x-csrf-token": "csrf-marker",
      accept: "application/json",
    });
    expect(requests[0].headers).not.toHaveProperty("x-inertia");
    expect(JSON.parse(requests[0].body)).toStrictEqual({ name: "Oak" });

    const command = useSubmission(
      mutation<undefined, null>(`${origin}/command`)
    );

    await expect(command.send()).resolves.toStrictEqual({
      kind: "success",
      data: null,
    });
    expect(requests[1].body).toBe("");
  });

  it("cancels stale JSON requests, refuses duplicates and isolates subsequent failures", async () => {
    const url = ref(`${origin}/slow`);
    const scope = effectScope();

    const submission = scope.run(() =>
      useSubmission(() => mutation(url.value))
    );

    if (!submission) {
      throw new Error("The submission effect scope was not active.");
    }

    const pending = submission.send({ name: "first" });
    await until(() => held.length > 0);
    await expect(submission.send({ name: "duplicate" })).resolves.toStrictEqual(
      { kind: "cancelled" }
    );
    expect(submission.processing).toBeTruthy();
    url.value = `${origin}/http`;
    await expect(pending).resolves.toStrictEqual({ kind: "cancelled" });
    const failure = { category: "http", status: 403 };
    await expect(submission.send({ name: "second" })).resolves.toMatchObject({
      kind: "failure",
      failure,
    });
    expect(submission.failure).toMatchObject(failure);

    if (submission.failure?.category !== "http") {
      throw new Error("Expected an HTTP failure");
    }

    expect(submission.failure.headers.get("X-Denial")).toBe("permission");

    url.value = `${origin}/slow`;
    const last = submission.send({ name: "last" });
    expect(submission.failure).toBeUndefined();
    scope.stop();
    await expect(last).resolves.toStrictEqual({ kind: "cancelled" });
    await expect(submission.send({ name: "disposed" })).resolves.toStrictEqual({
      kind: "cancelled",
    });
  });

  it("submits Valibot output and maps server errors back to Formisch", async () => {
    let form!: ReturnType<typeof useRenameDraft>;
    await renderToString(
      createSSRApp({
        setup() {
          form = useRenameDraft();

          return () => null;
        },
      })
    );
    const saved = form.save();
    expect(form.draft.isSubmitting).toBeTruthy();
    await saved;
    expect(form.draft.isSubmitting).toBeFalsy();
    expect(requests[0].body).toContain('name="_payload"\r\n\r\n{"name":"Oak"}');
    expect(form.field()).toStrictEqual(["Taken"]);
    expect(form.root()).toStrictEqual(["Invalid", "Check form"]);
  });

  it("returns scoped serializer wire paths and root errors after a 303, without owning fields", async () => {
    const first = useSubmission(target("/invalid"));
    const second = useSubmission(target("/invalid"));

    const expected = {
      kind: "invalid",
      errors: {
        name: "Taken",
        "members.0.email": "Invalid",
        _form: "Check form",
      },
    };

    await expect(first.send({ name: "draft" })).resolves.toStrictEqual(
      expected
    );
    await expect(second.send({ name: "draft" })).resolves.toStrictEqual(
      expected
    );
    expect(requests[0].headers["x-inertia-error-bag"]).not.toBe(
      requests[2].headers["x-inertia-error-bag"]
    );
    expect(first.failure).toBeUndefined();
  });

  it("classifies HTTP, non-Inertia protocol, network and request preparation failures", async ({
    onTestFinished,
  }) => {
    const cases = [
      ["/http", 403, "http"],
      ["/protocol", 200, "protocol"],
      ["/network", null, "network"],
    ] as const;

    for (const [url, status, category] of cases) {
      const submission = useSubmission(target(url));
      await expect(submission.send({ name: "draft" })).resolves.toMatchObject({
        kind: "failure",
        failure: { status, category },
      });
      expect(submission.failure).toMatchObject({ status, category });
      expect(submission.processing).toBeFalsy();
    }

    const remove = http.onRequest(() => {
      throw new Error("Preparation failed");
    });

    onTestFinished(remove);
    const submission = useSubmission(target());
    await expect(submission.send({ name: "draft" })).resolves.toStrictEqual({
      kind: "failure",
      failure: { status: null, category: "preparation" },
    });
    expect(submission.processing).toBeFalsy();
  });

  it("settles global before vetoes without issuing a request", async ({
    onTestFinished,
  }) => {
    const submission = useSubmission(target());
    onTestFinished(router.on("before", () => false));
    await expect(submission.send({ name: "draft" })).resolves.toStrictEqual({
      kind: "cancelled",
    });
    expect(requests).toHaveLength(0);
    expect(submission.processing).toBeFalsy();
  });

  it("does not dispatch a write cancelled as processing starts", async () => {
    const submission = useSubmission(mutation(`${origin}/json`));

    const stop = watch(() => submission.processing, submission.cancel, {
      flush: "sync",
    });

    await expect(submission.send({ name: "cancelled" })).resolves.toStrictEqual(
      { kind: "cancelled" }
    );
    stop();
    await submission.send({ name: "next" });
    expect(requests.map(({ body }) => JSON.parse(body))).toStrictEqual([
      { name: "next" },
    ]);
  });

  it("refuses a duplicate, settles cancellation and permits a fresh send", async () => {
    const submission = useSubmission(target("/slow"));
    const pending = submission.send({ name: "first" });
    await until(() => held.length > 0);
    await expect(submission.send({ name: "different" })).resolves.toStrictEqual(
      { kind: "cancelled" }
    );
    expect(requests).toHaveLength(1);
    submission.cancel();
    await expect(pending).resolves.toStrictEqual({ kind: "cancelled" });
    expect(submission.processing).toBeFalsy();
    const next = submission.send({ name: "next" });
    await until(() => held.length === 2);
    submission.cancel();
    await expect(next).resolves.toStrictEqual({ kind: "cancelled" });
  });

  it("cancels changed targets and disposal, rejects late completion and future sends", async () => {
    const url = ref("/slow");
    const scope = effectScope();
    const submission = scope.run(() => useSubmission(() => target(url.value)));

    if (!submission) {
      throw new Error("The submission effect scope was not active.");
    }

    const pending = submission.send({ name: "first" });
    await until(() => held.length > 0);
    url.value = "/save";
    await expect(pending).resolves.toStrictEqual({ kind: "cancelled" });
    const next = submission.send({ name: "current" });
    held[0].writeHead(200, { "X-Inertia": "true" });
    held[0].end(JSON.stringify(page({ name: "Stale" })));
    await expect(next).resolves.toStrictEqual({ kind: "success" });
    expect(submission.failure).toBeUndefined();
    url.value = "/slow";
    const last = submission.send({ name: "last" });
    scope.stop();
    await expect(last).resolves.toStrictEqual({ kind: "cancelled" });
    await expect(submission.send({ name: "disposed" })).resolves.toStrictEqual({
      kind: "cancelled",
    });
  });

  it("supports real multipart files without setting a multipart boundary itself", async () => {
    const submission = useSubmission({
      ...target(),
      endpoint: { ...endpoint, uploads: { cover: false } },
    });

    await expect(
      submission.send({
        name: "Upload",
        cover: new File(["cover bytes"], "cover.txt"),
      })
    ).resolves.toStrictEqual({ kind: "success" });
    expect(requests[0].headers["content-type"]).toMatch(
      /^multipart\/form-data; boundary=/u
    );
    expect(requests[0].body).toContain('filename="cover.txt"');
    expect(requests[0].body).toContain("cover bytes");
    expect(requests[0].body).toContain(
      'name="_payload"\r\n\r\n{"name":"Upload"}'
    );
  });

  it("keeps JSON values and repeated uploads separate on mutations", async () => {
    const upload = mutation<{
      active: boolean;
      note: string | null;
      tags: string[];
      attachments: File[];
    }>(`${origin}/json`);

    const submission = useSubmission({
      ...upload,
      endpoint: { ...upload.endpoint, uploads: { attachments: true } },
    });

    await expect(
      submission.send({
        active: false,
        note: null,
        tags: [],
        attachments: [new File(["one"], "a.txt"), new File(["two"], "b.txt")],
      })
    ).resolves.toStrictEqual({ kind: "success", data: { id: 42 } });
    const [{ body, headers }] = requests;

    const data = await new Response(body, {
      headers: { "Content-Type": String(headers["content-type"]) },
    }).formData();

    expect([...data.keys()]).toStrictEqual([
      "attachments[0]",
      "attachments[1]",
      "_payload",
    ]);
    expect(data.get("_payload")).toBe('{"active":false,"note":null,"tags":[]}');
  });

  it("enforces same-action getters and releases failed attempts", async () => {
    const other = ref(false);

    const submission = useSubmission(() => ({
      ...target(),
      endpoint: other.value ? { ...endpoint, name: "other" } : endpoint,
    }));

    other.value = true;
    await expect(submission.send({ name: "draft" })).resolves.toMatchObject({
      kind: "failure",
      failure: { category: "preparation" },
    });
    other.value = false;
    expect(requests).toHaveLength(0);
    expect(submission.processing).toBeFalsy();
    await expect(submission.send({ name: "next" })).resolves.toStrictEqual({
      kind: "success",
    });
    expect(submission.failure).toBeUndefined();
  });

  it("infers payload, options and result from the write target", () => {
    const check = async () => {
      const submission = useSubmission(target());
      const redirect = await submission.send({ name: "ok" });

      if (redirect.kind === "success") {
        // @ts-expect-error Redirects do not return JSON data.
        void redirect.data;
      }

      // @ts-expect-error Payload cannot widen the inferred endpoint body.
      submission.send({ name: 123 });
      // @ts-expect-error Missing required wire body.
      submission.send({ cover: null });
      // @ts-expect-error Formisch raw input is not transformed output.
      submission.send({ displayName: "raw" });

      const read = {
        ...target(),
        method: "get" as const,
        endpoint: { ...endpoint, method: "get" as const },
      };

      // @ts-expect-error Reads are not form writes.
      useSubmission(read);

      const json = useSubmission(mutation("/json"));
      const result = await json.send({ name: "ok" });

      if (result.kind === "success") {
        const id: number = result.data.id;
        void id;
        // @ts-expect-error Only the generated response fields are present.
        void result.data.typo;
      }

      // @ts-expect-error JSON requests are not visits.
      json.send({ name: "ok" }, { preserveScroll: true });
      // @ts-expect-error Object writes require a body.
      json.send();
      // @ts-expect-error Bodyless commands take no placeholder payload.
      useSubmission(mutation<undefined>("/command")).send({});
      await useSubmission(mutation<{ name: string }[]>("/bulk")).send([]);
      // @ts-expect-error Callbacks do not belong in visit options.
      submission.send({ name: "ok" }, { onSuccess: () => {} });
      // @ts-expect-error Instant visits are deliberately excluded.
      submission.send({ name: "ok" }, { component: "Other" });
      // @ts-expect-error Processing is readonly.
      submission.processing = false;

      const nested: Target<
        Endpoint<
          undefined,
          undefined,
          { members: { email: string }[] },
          undefined,
          "redirect",
          "post",
          false
        >
      > = {
        ...target(),
        endpoint: { ...endpoint, __types: undefined },
      };

      const nestedResult = await useSubmission(nested).send({ members: [] });

      if (nestedResult.kind === "invalid") {
        const message: string | undefined =
          nestedResult.errors["members.0.email"];

        void message;
        // @ts-expect-error Unknown error key.
        void nestedResult.errors.typo;
      }
    };

    expect(check).toBeTypeOf("function");
  });
});
