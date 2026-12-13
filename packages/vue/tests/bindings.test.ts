import { router, http as transport } from "@inertiajs/core";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createSSRApp, effectScope } from "vue";

import { useAction, useRequest } from "../src/bindings.js";
import { installLiaison, useLiaison } from "../src/context.js";

const origin = new URL("https://example.test/");

const rename = () =>
  useAction(
    { name: "" },
    "post",
    ({ id }: { id: string }) => `/projects/${id}/rename`
  );

const response = (
  status: number,
  body: { items?: string[]; errors?: { q: string[] } }
) => ({ status, data: JSON.stringify(body), headers: {} });

describe("Vue bindings", () => {
  beforeEach(() => {
    vi.stubGlobal("window", { location: origin });
    vi.stubGlobal("document", {
      baseURI: origin.href,
      querySelector: (selector: string) =>
        selector === 'meta[name="liaison-csrf"]'
          ? { content: "csrf-token" }
          : null,
    });
    vi.stubGlobal("FileList", class FileList extends Array<File> {});
  });

  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it("keeps each app's Symfony functions in its own context", () => {
    const first = createSSRApp({});
    const second = createSSRApp({});
    const en = { path: () => "/projects", trans: () => "Projects" };
    const fr = { path: () => "/projets", trans: () => "Projets" };
    installLiaison(first, en);
    installLiaison(second, fr);

    expect(first.runWithContext(() => useLiaison())).toBe(en);
    expect(second.runWithContext(() => useLiaison())).toBe(fr);
  });

  it("binds the current route parameters without losing form options or errors", () => {
    const { form, submit } = rename();
    const other = rename();

    const visit = vi
      .spyOn(form, "submit")
      .mockImplementation(vi.fn<() => void>());

    const onSuccess = vi.fn<() => void>();
    submit({ id: "42" }, { preserveScroll: true, onSuccess });

    expect(visit).toHaveBeenCalledWith(
      { method: "post", url: "/projects/42/rename" },
      expect.objectContaining({
        headers: { "X-CSRF-Token": "csrf-token" },
        onSuccess,
        preserveScroll: true,
      })
    );
    form.setError("name", "Enter a name");
    expect(other.form.errors.name).toBeUndefined();
  });

  it("tracks failed form visits without suppressing the caller's error policy", () => {
    const post = vi.spyOn(router, "post").mockReturnValue(undefined);
    const { form, failure, submit } = rename();
    const onNetworkError = vi.fn<() => boolean>(() => false);
    submit({ id: "42" }, { onNetworkError });

    const options = post.mock.calls[0]?.[2];
    expect(options?.onNetworkError?.(new Error("Offline"))).toBeFalsy();
    expect(failure.value?.status).toBeNull();
    expect(form.hasErrors).toBeFalsy();

    options?.onHttpException?.(response(403, {}));
    expect(failure.value?.status).toBe(403);
    options?.onStart?.(expect.anything());
    expect(failure.value).toBeUndefined();
  });

  it("passes the same field and form errors to the callback", () => {
    const post = vi.spyOn(router, "post").mockReturnValue(undefined);
    const { form, failure, submit } = rename();
    const onError = vi.fn<() => void>();
    submit({ id: "42" }, { onError });

    post.mock.calls[0]?.[2]?.onError?.({
      name: "Required",
      _form: "Check your changes",
    });
    expect(form.errors.name).toBe("Required");
    expect(form.errors._form).toBe("Check your changes");
    expect(onError).toHaveBeenCalledWith(form.errors);
    expect(failure.value).toBeUndefined();
  });

  it("runs only the newest queued search after cancellation finishes", async () => {
    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockImplementationOnce(async ({ signal }) => {
        await Promise.resolve();
        signal?.throwIfAborted();

        return response(200, { items: ["old"] });
      })
      .mockResolvedValueOnce(response(200, { items: ["Vue"] }));

    const { http, data, failure, execute } = useRequest(
      { q: "V" },
      "get",
      "/search"
    );

    const first = execute();
    http.q = "Vu";
    const middle = execute();
    http.q = "Vue";
    const last = execute();

    await expect(Promise.all([first, middle, last])).resolves.toStrictEqual([
      undefined,
      undefined,
      { items: ["Vue"] },
    ]);
    expect(request.mock.calls.map(([config]) => config.url)).toStrictEqual([
      "/search?q=V",
      "/search?q=Vue",
    ]);
    expect(data.value).toStrictEqual({ items: ["Vue"] });
    expect(http.processing).toBeFalsy();
    expect(failure.value).toBeUndefined();
  });

  it("discards late results when a search is cleared, even if the client ignores abort", async () => {
    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockResolvedValueOnce(response(200, { items: ["old"] }));

    const { http, data, clearResult, execute } = useRequest(
      { q: "old" },
      "get",
      "/search"
    );

    const onSuccess = vi.fn<() => void>();
    const result = execute({ onSuccess });
    http.q = "";
    clearResult();
    await expect(result).resolves.toBeUndefined();
    expect(request.mock.calls[0]?.[0].signal?.aborted).toBeTruthy();
    expect(data.value).toBeUndefined();
    expect(http.q).toBe("");
    expect(onSuccess).not.toHaveBeenCalled();
  });

  it("cancels scoped reads on disposal and lets writes finish", async () => {
    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockResolvedValue(response(200, {}));

    const scope = effectScope();

    const work = scope.run(() => [
      useRequest({}, "get", "/search").execute(),
      useRequest({}, "patch", "/preferences").execute(),
    ]);

    scope.stop();
    await expect(Promise.all(work ?? [])).resolves.toStrictEqual([
      undefined,
      {},
    ]);
    expect(
      request.mock.calls.map(([config]) => config.signal?.aborted)
    ).toStrictEqual([true, false]);
  });

  it("distinguishes idle and loading from a successful empty search", async () => {
    vi.spyOn(transport.getClient(), "request").mockResolvedValueOnce(
      response(200, { items: [] })
    );

    const { http, execute, data } = useRequest<
      { q: string },
      { items: string[] }
    >({ q: "empty" }, "get", "/search");

    expect(data.value).toBeUndefined();
    const pending = execute();
    expect(http.processing).toBeTruthy();
    await pending;
    expect(data.value).toStrictEqual({ items: [] });
  });

  it("displays field errors and uses the corrected query", async () => {
    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockResolvedValueOnce(response(422, { errors: { q: ["Too short"] } }))
      .mockResolvedValueOnce(response(200, { items: ["Vue"] }));

    const { http, execute, failure, data } = useRequest<
      { q: string },
      { items: string[] }
    >({ q: "empty" }, "get", "/search");

    http.q = "v";
    await expect(execute()).resolves.toBeUndefined();
    expect(http.errors.q).toBe("Too short");
    expect(failure.value).toBeUndefined();

    http.q = "Vue";
    await execute();
    expect(request).toHaveBeenLastCalledWith(
      expect.objectContaining({ url: "/search?q=Vue" })
    );

    expect(data.value).toStrictEqual({ items: ["Vue"] });
  });

  it("clears the last result or errors and keeps the edited query", async () => {
    vi.spyOn(transport.getClient(), "request")
      .mockResolvedValueOnce(response(200, { items: ["Vue"] }))
      .mockResolvedValueOnce(response(422, { errors: { q: ["Too short"] } }))
      .mockResolvedValueOnce(response(503, {}));

    const { http, execute, clearResult, data, failure } = useRequest(
      { q: "Vue" },
      "get",
      "/search"
    );

    await execute();
    http.q = "v";
    clearResult();
    expect(data.value).toBeUndefined();

    await execute();
    clearResult();
    expect(http.hasErrors).toBeFalsy();

    await execute();
    clearResult();
    expect(failure.value).toBeUndefined();
    expect(http.q).toBe("v");
  });

  it("protects writes and reports HTTP failures separately from field errors", async () => {
    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockResolvedValueOnce(response(403, {}));

    const { http, failure, execute } = useRequest(
      { compact: true },
      "patch",
      "/preferences"
    );

    const onHttpException = vi.fn<() => void>();
    await execute({ onHttpException });
    expect(request).toHaveBeenCalledWith(
      expect.objectContaining({
        method: "patch",
        headers: expect.objectContaining({ "X-CSRF-Token": "csrf-token" }),
      })
    );
    expect(onHttpException).toHaveBeenCalledOnce();
    expect(failure.value?.status).toBe(403);
    expect(http.hasErrors).toBeFalsy();
  });

  it("sends a matching Symfony double-submit cookie and header for opted-in hosts", async () => {
    vi.stubGlobal("document", {
      baseURI: origin.href,
      querySelector: () => ({
        content: "csrf-token",
        dataset: { doubleSubmit: "" },
      }),
      cookie: "",
    });
    let sent = "";

    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockImplementationOnce(() => {
        sent = document.cookie;

        return Promise.resolve(response(200, {}));
      });

    await useRequest({ compact: true }, "patch", "/preferences").execute();
    const nonce = sent.split("_").at(-1)?.split("=")[0];
    expect(sent).toContain(`__Host-csrf-token_${nonce}=csrf-token;`);
    expect(request).toHaveBeenCalledWith(
      expect.objectContaining({
        headers: expect.objectContaining({
          "csrf-token": nonce,
          "X-CSRF-Token": nonce,
        }),
      })
    );
    expect(document.cookie).toContain("Max-Age=0");
  });

  it("propagates callback errors even when the response was handled", async () => {
    vi.spyOn(transport.getClient(), "request").mockResolvedValueOnce(
      response(403, {})
    );
    const { execute } = useRequest({ q: "" }, "get", "/search");

    await expect(
      execute({
        onFinish() {
          throw new Error("Callback failed");
        },
      })
    ).rejects.toThrow("Callback failed");
  });

  it("ignores cancellation and keeps an offline draft for manual retry", async () => {
    const request = vi
      .spyOn(transport.getClient(), "request")
      .mockRejectedValueOnce(new DOMException("Cancelled", "AbortError"))
      .mockRejectedValueOnce(new TypeError("Offline"));

    const { http, failure, execute } = useRequest(
      { compact: true },
      "patch",
      "/preferences"
    );

    await execute();
    expect(failure.value).toBeUndefined();
    await execute();
    expect(failure.value?.status).toBeNull();
    expect(http.compact).toBeTruthy();
    expect(request).toHaveBeenCalledTimes(2);
  });
});
