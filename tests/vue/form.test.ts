/* oxlint-disable vitest/max-expects -- Exercise draft and submission state across each lifecycle. */
import { http, router } from "@inertiajs/core";
import type { ActiveVisit, Page, VisitOptions } from "@inertiajs/core";
import { afterEach, describe, expect, it, vi } from "vitest";
import { nextTick } from "vue";

import type { Endpoint, Target } from "../../frontend/runtime/endpoint.js";
import { useForm } from "../../frontend/runtime/form.js";

type Redirect<T> = Target<
  Endpoint<undefined, undefined, T, never, "redirect", "post", false>
>;

const target: Redirect<{
  name: string;
  note?: string;
  cover: File | null;
  pages: File[];
  rows?: { email: string }[];
}> = {
  url: "/save",
  method: "post",
  locale: "en",
  endpoint: {
    name: "save",
    method: "post",
    kind: "redirect",
    uploads: { cover: false, pages: true },
    variables: [],
    localized: false,
    routes: {},
  },
};

const mutation: Target<
  Endpoint<
    undefined,
    undefined,
    { name: string },
    { id: number },
    "mutation",
    "post",
    false
  >
> = {
  ...target,
  endpoint: {
    ...target.endpoint,
    kind: "mutation",
    uploads: undefined,
    __types: undefined,
  },
};

const create = () => useForm(target, { name: "initial" });

const browser = () => {
  const location = new URL("https://example.test/");
  vi.stubGlobal("window", { location });
  vi.stubGlobal("document", { baseURI: location.href });
};

const controlled = () => {
  browser();
  const visits: VisitOptions[] = [];
  vi.spyOn(router, "visit").mockImplementation((_url, options = {}) => {
    visits.push(options);
    options.onCancelToken?.({ cancel: () => options.onCancel?.() });
  });

  return visits;
};

const finish = (visit: VisitOptions) => {
  // SAFETY: The controlled visit supplies only the callbacks used by the transport.
  visit.onFinish?.(visit as ActiveVisit);
};

const success = async (visit: VisitOptions) => {
  // SAFETY: Only the page's errors matter for this visit.
  await visit.onSuccess?.({ props: { errors: {} } } as Page);
  finish(visit);
};

const change = (files: File[]) => {
  const event = new Event("change");
  Object.defineProperty(event, "target", { value: { files } });

  return event;
};

describe(useForm, () => {
  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it("edits omitted optional keys and resets the same reactive draft without requiring browser globals", () => {
    vi.stubGlobal("File", undefined);
    vi.stubGlobal("DataTransfer", undefined);
    const form = create();
    const { fields } = form;
    expect(fields).toStrictEqual({ name: "initial", cover: null, pages: [] });
    expect(form.isDirty).toBeFalsy();
    fields.note = "added";
    expect(form.isDirty).toBeTruthy();
    form.reset();
    expect(fields).not.toHaveProperty("note");
    expect(form.isDirty).toBeFalsy();
    expect(form.file("cover")).toMatchObject({
      type: "file",
      multiple: false,
      name: "cover",
    });
  });

  it("snapshots nested edits and advances defaults to what was sent, not later edits", async () => {
    const visits = controlled();
    const rows = [{ email: "initial" }];
    const form = useForm(target, { name: "initial", rows });
    rows[0].email = "outside";
    expect(form.fields.rows?.[0].email).toBe("initial");
    form.fields.rows = [{ email: "submitted" }];
    const pending = form.submit({ preserveScroll: false });
    form.fields.rows[0].email = "edited";
    expect(visits[0].preserveScroll).toBeFalsy();
    // SAFETY: An endpoint with upload metadata always sends a multipart body.
    expect((visits[0].data as FormData).get("_payload")).toBe(
      JSON.stringify({ name: "initial", rows: [{ email: "submitted" }] })
    );
    await success(visits[0]);
    await expect(pending).resolves.toStrictEqual({ kind: "success" });
    expect(form.fields.rows[0].email).toBe("edited");
    expect(form.isDirty).toBeTruthy();
    form.reset();
    expect(form.fields.rows[0].email).toBe("submitted");
    expect(form.isDirty).toBeFalsy();
  });

  it("honors explicit defaults during a visit but never saves files as defaults", async () => {
    const visits = controlled();
    const cover = new File([], "cover");
    const form = useForm(target, { name: "initial", cover });
    expect(form.fields.cover).toBe(cover);
    expect(form.isDirty).toBeTruthy();
    const pending = form.submit();
    // SAFETY: This visit carries the selected cover as a multipart file.
    expect((visits[0].data as FormData).get("cover")).toBe(cover);
    form.fields.name = "chosen";
    form.defaults();
    expect(form.isDirty).toBeTruthy();
    await success(visits[0]);
    await pending;
    expect(form.fields.cover).toBeNull();
    expect(form.isDirty).toBeFalsy();
    form.fields.name = "later";
    form.reset();
    expect(form.fields.name).toBe("chosen");
    expect(form.fields.cover).toBeNull();
  });

  it("clears only unchanged files, comparing identity and order even for identical metadata", async () => {
    const visits = controlled();
    const form = create();
    const a = new File([], "same", { lastModified: 1 });
    const b = new File([], "same", { lastModified: 1 });
    form.fields.cover = a;
    form.fields.pages = [a, b];
    const pending = form.submit();
    form.fields.cover = b;
    form.fields.pages.reverse();
    await success(visits[0]);
    await pending;
    expect(form.fields.cover).toBe(b);
    expect(form.fields.pages[0]).toBe(b);
    expect(form.isDirty).toBeTruthy();
    const next = form.submit();
    form.fields.pages = [b, a];
    await success(visits[1]);
    await next;
    expect(form.fields.cover).toBeNull();
    expect(form.fields.pages).toStrictEqual([]);
    expect(form.isDirty).toBeFalsy();
  });

  it("replaces native selections and writes to the DOM only on mismatch", async () => {
    class Transfer {
      files: File[] = [];
      items = { add: (file: File) => this.files.push(file) };
    }

    const transfer = vi.fn<typeof Transfer>(Transfer);
    vi.stubGlobal("DataTransfer", transfer);
    const form = create();
    const cover = form.file("cover");
    const pages = form.file("pages");
    expect(pages).toMatchObject({
      type: "file",
      name: "pages[]",
      multiple: true,
    });
    const a = new File([], "first");
    const b = new File([], "second");
    cover.onChange(change([a]));
    expect(form.fields.cover).toBe(a);
    cover.onChange(change([]));
    expect(form.fields.cover).toBeNull();
    pages.onChange(change([a]));
    pages.onChange(change([b, a]));
    expect(form.fields.pages).toHaveLength(2);
    expect(form.fields.pages[0]).toBe(b);

    // SAFETY: The binding only touches these two native properties.
    const input = {
      ...({} as HTMLInputElement),
      files: [b, a],
      value: "chosen",
    };

    pages.ref(input);
    await nextTick();
    expect(transfer).not.toHaveBeenCalled();
    form.fields.pages.reverse();
    await nextTick();
    expect(input.files[0]).toBe(a);
    pages.ref(input);
    expect(transfer).toHaveBeenCalledOnce();
    form.reset();
    await nextTick();
    expect(input.value).toBe("");
    pages.ref(null);
    form.fields.pages = [b];
    await nextTick();
    expect(transfer).toHaveBeenCalledOnce();
  });

  it("replaces invalid paths, preserves validation on failure or cancel, and ignores stale visits", async () => {
    const visits = controlled();
    const form = create();
    form.fields.name = "draft";
    const first = form.submit();
    await visits[0].onError?.({
      name: "Taken",
      "rows.0.email": "Invalid",
      _form: "Check",
    });
    finish(visits[0]);
    await first;
    expect(form.errors["rows.0.email"]).toBe("Invalid");
    form.clearErrors("rows.0.email", "_form");
    expect(form.errors).toStrictEqual({ name: "Taken" });
    const second = form.submit();
    visits[1].onHttpException?.({ status: 403, data: "", headers: {} });
    finish(visits[1]);
    await second;
    expect(form.failure).toMatchObject({ status: 403 });
    expect(form.errors.name).toBe("Taken");
    const third = form.submit();
    visits[2].onProgress?.({
      percentage: 50,
      progress: 0.5,
      loaded: 1,
      total: 2,
    });
    expect(form.progress).toBe(50);
    await expect(form.submit()).resolves.toStrictEqual({ kind: "cancelled" });
    form.cancel();
    await expect(third).resolves.toStrictEqual({ kind: "cancelled" });
    expect(form.progress).toBeNull();
    const fourth = form.submit();
    await success(visits[2]);
    expect(form.processing).toBeTruthy();
    expect(form.errors.name).toBe("Taken");
    await visits[3].onError?.({ note: "Required" });
    finish(visits[3]);
    await fourth;
    expect(form.errors).toStrictEqual({ note: "Required" });
    expect(form.fields.name).toBe("draft");
    form.clearErrors();
    expect(form.errors).toStrictEqual({});
  });

  it("returns the JSON result, takes the first message and clears validation on success", async () => {
    browser();
    vi.spyOn(http.getClient(), "request")
      .mockResolvedValueOnce({
        status: 422,
        data: JSON.stringify({
          errors: { name: ["Taken", "Other"], _form: ["Check"] },
        }),
        headers: {},
      })
      .mockResolvedValueOnce({
        status: 200,
        data: JSON.stringify({ id: 42 }),
        headers: {},
      });
    const form = useForm(mutation, { name: "initial" });
    form.fields.name = "draft";
    await expect(form.submit()).resolves.toMatchObject({ kind: "invalid" });
    expect(form.errors).toStrictEqual({ name: "Taken", _form: "Check" });
    await expect(form.submit()).resolves.toStrictEqual({
      kind: "success",
      data: { id: 42 },
    });
    expect(form.errors).toStrictEqual({});
    expect(form.isDirty).toBeFalsy();
  });

  it("restricts forms, file keys, validation paths and options to the endpoint", () => {
    // oxlint-disable-next-line unicorn/consistent-function-scoping -- Compile-only checks never execute.
    const check = (
      list: Redirect<string[]>,
      empty: Redirect<undefined>,
      union: typeof target | typeof mutation
    ) => {
      const form = create();
      form.fields.note = "optional";
      // @ts-expect-error Wrong optional field type.
      form.fields.note = 1;
      // @ts-expect-error Required non-file fields cannot be omitted.
      useForm(target, {});
      // @ts-expect-error Unknown initial fields are not sent.
      useForm(target, { name: "ok", typo: true });
      // @ts-expect-error Targets must be snapshots.
      useForm(() => target, { name: "ok" });
      // @ts-expect-error Lists have no named fields.
      useForm(list, []);
      // @ts-expect-error Bodyless commands have no fields.
      useForm(empty, {});
      // @ts-expect-error Narrow before creating a form.
      useForm(union, { name: "ok" });
      // @ts-expect-error Only file fields can be bound.
      form.file("name");
      // @ts-expect-error A row list is not a file array.
      form.file("rows");
      // @ts-expect-error Array paths require an index.
      form.clearErrors("rows.email");
      // @ts-expect-error JSON writes cannot accept visit options.
      useForm(mutation, { name: "ok" }).submit({ preserveScroll: true });
      // @ts-expect-error Method belongs to the target.
      form.submit({ method: "delete" });
    };

    expect(check).toBeTypeOf("function");
  });
});
