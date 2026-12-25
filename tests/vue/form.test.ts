/* oxlint-disable vitest/max-expects -- Form lifecycle cases assert the original field store and transport together. */
/* oxlint-disable unicorn/consistent-function-scoping -- Compile-only closures stay next to their contract assertions and must not execute. */
import { config, http, router } from "@inertiajs/core";
import type { ActiveVisit, Page, VisitOptions } from "@inertiajs/core";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { effectScope, nextTick, ref } from "vue";

import type { Endpoint, Target } from "../../frontend/runtime/endpoint.js";
import { useForm } from "../../frontend/runtime/form.js";

const endpoint: Endpoint<
  undefined,
  undefined,
  {
    name: string;
    note?: string;
    cover?: File | null;
    files?: File[];
    rows?: { email: string }[];
  },
  undefined,
  "form",
  "patch",
  false
> = {
  name: "save",
  method: "patch",
  capability: "form",
  variables: [],
  localized: false,
  routes: {},
};

const target: Target<typeof endpoint> = {
  url: "/save",
  locale: "en",
  method: "patch",
  endpoint,
};

const mutation: Target<
  Endpoint<
    undefined,
    undefined,
    { name: string },
    { id: number },
    "mutation",
    "patch",
    false
  >
> = {
  ...target,
  endpoint: { ...endpoint, capability: "mutation", __types: undefined },
};

const create = () =>
  useForm(target, { name: "initial", note: undefined, cover: null, files: [] });

// Only the transport boundary is intercepted here; field/default/dirty state is real Inertia.
const controlled = () => {
  const visits: VisitOptions[] = [];
  vi.spyOn(router, "visit").mockImplementation((_url, options = {}) => {
    visits.push(options);
    // SAFETY: This boundary double supplies only the visit callbacks under test.
    const visit = options as ActiveVisit;

    if (options.onBefore?.(visit) === false) {
      return;
    }

    options.onCancelToken?.({
      cancel() {
        options.onCancel?.();
        options.onFinish?.(visit);
      },
    });
    options.onStart?.(visit);
  });

  return visits;
};

const success = async (visit: VisitOptions) => {
  // SAFETY: Form callbacks in these tests use only page errors, not navigation metadata.
  await visit.onSuccess?.({ props: { errors: {} } } as Page);
  // SAFETY: This mirrors the same controlled visit passed at start.
  visit.onFinish?.(visit as ActiveVisit);
};

describe("target-bound model form", () => {
  beforeEach(() => {
    vi.stubGlobal("window", { location: new URL("https://example.test/") });
    vi.stubGlobal("FileList", class FileList extends Array<File> {});
    vi.useFakeTimers();
  });
  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.useRealTimers();
  });

  it("binds an HTML-safe native form and synchronously prevents DOM submission", async () => {
    const visits = controlled();
    const form = create();
    form.name = "from model";
    const event = new Event("submit", { cancelable: true });
    form.bind.onSubmit(event);
    expect(event.defaultPrevented).toBeTruthy();
    expect(form.bind).toMatchObject({ action: "/save", method: "post" });
    expect(router.visit).toHaveBeenCalledWith(
      "/save",
      expect.objectContaining({
        method: "patch",
        data: { name: "from model", note: undefined, cover: null, files: [] },
      })
    );
    expect(form.processing).toBeTruthy();
    await expect(form.submit()).resolves.toStrictEqual({ kind: "cancelled" });
    expect(visits).toHaveLength(1);
    await success(visits[0]);
  });

  it("binds JSON writes, retains invalid drafts and adopts successful defaults without a visit", async () => {
    const visits = controlled();

    const request = vi
      .spyOn(http.getClient(), "request")
      .mockResolvedValueOnce({
        status: 422,
        data: JSON.stringify({ errors: { name: ["Taken"], _form: "Check" } }),
        headers: {},
      })
      .mockResolvedValueOnce({
        status: 200,
        data: JSON.stringify({ id: 42 }),
        headers: {},
      });

    const form = useForm(mutation, { name: "initial" });
    form.name = " draft ";
    form.transform(({ name }) => ({ name: name.trim() }));
    const event = new Event("submit", { cancelable: true });
    form.bind.onSubmit(event);
    expect(event.defaultPrevented).toBeTruthy();
    expect(form.processing).toBeTruthy();
    await vi.advanceTimersByTimeAsync(0);
    expect(request).toHaveBeenCalledWith(
      expect.objectContaining({ method: "patch", data: { name: "draft" } })
    );
    expect(form.name).toBe(" draft ");
    expect(form.errors).toStrictEqual({ name: "Taken", _form: "Check" });
    expect(form.failure).toBeUndefined();
    expect(form.isDirty).toBeTruthy();
    const result = await form.submit();
    expect(result).toStrictEqual({ kind: "success", data: { id: 42 } });
    expect(form.hasErrors).toBeFalsy();
    expect(form.wasSuccessful).toBeTruthy();
    expect(form.recentlySuccessful).toBeTruthy();
    form.name = "changed";
    form.reset();
    expect(form.name).toBe(" draft ");
    expect(visits).toHaveLength(0);
  });

  it("protects destinations/payloads and strips unsupported modes even from untyped options", async () => {
    const visits = controlled();
    const form = create();

    const options = {
      preserveScroll: true,
      method: "delete",
      url: "/other",
      data: { name: "wrong" },
      component: "Other",
      prefetch: true,
    };

    const pending = form.submit(options);
    expect(router.visit).toHaveBeenCalledWith(
      "/save",
      expect.objectContaining({
        method: "patch",
        data: form.data(),
        component: null,
        prefetch: false,
      })
    );
    await success(visits[0]);
    await expect(pending).resolves.toStrictEqual({ kind: "success" });
  });

  it("keeps optional fields, files and dirty tracking in the original Inertia store", async () => {
    const visits = controlled();
    const form = create();
    const file = new File(["image"], "cover.png");
    form.note = "edited";
    form.cover = file;
    form.files = [file];
    await nextTick();
    expect(form.isDirty).toBeTruthy();
    expect(form.data()).toStrictEqual({
      name: "initial",
      note: "edited",
      cover: file,
      files: [file],
    });
    const pending = form.submit();
    visits[0].onProgress?.({
      percentage: 50,
      progress: 0.5,
      loaded: 1,
      total: 2,
    });
    expect(form.progress?.percentage).toBe(50);
    form.cancel();
    await expect(pending).resolves.toStrictEqual({ kind: "cancelled" });
    expect(form.progress).toBeNull();
    expect(form.cover).toBe(file);
    form.reset();
    expect(form.note).toBeUndefined();
    expect(form.cover).toBeNull();
  });

  it("transforms typed data, updates successful defaults and exposes no unbound chaining", async () => {
    const visits = controlled();
    const form = create();
    form.name = " edited ";
    expect(
      form.transform(({ name, ...rest }) => ({ ...rest, name: name.trim() }))
    ).toBeUndefined();
    const pending = form.submit();
    expect(visits[0].data).toMatchObject({ name: "edited" });
    expect(
      form.setError({ name: "Taken", _form: "Check the form" })
    ).toBeUndefined();
    await success(visits[0]);
    await pending;
    await nextTick();
    expect(form.wasSuccessful).toBeTruthy();
    expect(form.recentlySuccessful).toBeTruthy();
    expect(form.hasErrors).toBeFalsy();
    expect(form.isDirty).toBeFalsy();
    form.name = "later";
    form.reset();
    expect(form.name).toBe(" edited ");
    await vi.advanceTimersByTimeAsync(
      config.get("form.recentlySuccessfulDuration")
    );
    expect(form.recentlySuccessful).toBeFalsy();
    expect(form.defaults("name", "saved")).toBeUndefined();
    expect(form.resetAndClearErrors()).toBeUndefined();
    expect(form.name).toBe("saved");
  });

  it("keeps edits made during a save dirty and resets to the submitted draft", async () => {
    const visits = controlled();
    const form = create();
    form.name = "submitted";
    const pending = form.submit();
    form.name = "still editing";
    form.files?.push(new File(["draft"], "next.txt"));
    await success(visits[0]);
    await pending;
    await nextTick();
    expect(form.name).toBe("still editing");
    expect(form.isDirty).toBeTruthy();
    expect(visits[0].data).toMatchObject({ name: "submitted", files: [] });
    form.reset();
    expect(form.name).toBe("submitted");
    expect(form.files).toStrictEqual([]);
  });

  it("honors defaults explicitly chosen in onSuccess", async () => {
    const visits = controlled();
    const form = create();

    const pending = form.submit({
      onSuccess() {
        form.defaults({ name: "canonical" });
      },
    });

    await success(visits[0]);
    await pending;
    form.reset();
    expect(form.name).toBe("canonical");
  });

  it("clears unseeded validation paths without adding fields to the draft", () => {
    const form = useForm(target, { name: "draft" });
    form.setError({ name: "Taken", "rows.0.email": "Invalid", _form: "Check" });
    expect(form.errors["rows.0.email"]).toBe("Invalid");
    form.clearErrors("rows.0.email", "_form");
    expect(form.errors).toStrictEqual({ name: "Taken" });
    expect(form.hasErrors).toBeTruthy();
    form.clearErrors();
    expect(form.hasErrors).toBeFalsy();
    expect(form.data()).toStrictEqual({ name: "draft" });
  });

  it("retains draft and typed wire/root errors separately from failures", async () => {
    const visits = controlled();
    const form = create();
    form.name = "draft";
    const onError = vi.fn<(errors: typeof form.errors) => void>();
    const first = form.submit({ onError });
    await visits[0].onError?.({
      name: "Taken",
      _form: "Check",
      cover: "Wrong file",
    });
    // SAFETY: Controlled visit metadata is irrelevant to the finish callback.
    visits[0].onFinish?.(visits[0] as ActiveVisit);
    await expect(first).resolves.toMatchObject({
      kind: "invalid",
      errors: { name: "Taken", _form: "Check", cover: "Wrong file" },
    });
    expect(onError).toHaveBeenCalledWith(form.errors);
    expect(form.hasErrors).toBeTruthy();
    expect(form.failure).toBeUndefined();
    form.clearErrors("_form");
    expect(form.errors._form).toBeUndefined();
    const second = form.submit();
    visits[1].onHttpException?.({ status: 403, data: "", headers: {} });
    // SAFETY: Controlled visit metadata is irrelevant to the finish callback.
    visits[1].onFinish?.(visits[1] as ActiveVisit);
    await second;
    expect(form.failure).toStrictEqual({ status: 403, category: "http" });
    expect(form.name).toBe("draft");
    expect(form.errors.name).toBe("Taken");
  });

  it("ignores late success and finish after resubmitting to the same target", async () => {
    const visits = controlled();
    const form = create();
    const first = form.submit();
    form.cancel();
    await expect(first).resolves.toStrictEqual({ kind: "cancelled" });
    form.setError({ name: "Current" });
    const second = form.submit();
    await success(visits[0]);
    expect(form.processing).toBeTruthy();
    expect(form.wasSuccessful).toBeFalsy();
    expect(form.errors.name).toBe("Current");
    await success(visits[1]);
    await expect(second).resolves.toStrictEqual({ kind: "success" });
  });

  it("cancels reactive target work, suppresses late errors and never resets the draft", async () => {
    const visits = controlled();
    const id = ref(1);
    const scope = effectScope();

    const form = scope.run(() =>
      useForm(() => ({ ...target, url: `/save/${id.value}` }), {
        name: "draft",
      })
    );

    if (!form) {
      throw new Error("The form effect scope was not active.");
    }

    const first = form.submit();
    id.value = 2;
    await expect(first).resolves.toStrictEqual({ kind: "cancelled" });
    expect(form.bind.action).toBe("/save/2");
    const second = form.submit();
    await visits[0].onError?.({ name: "Stale" });
    expect(form.errors).toStrictEqual({});
    expect(form.processing).toBeTruthy();
    scope.stop();
    await expect(second).resolves.toStrictEqual({ kind: "cancelled" });
    await expect(form.submit()).resolves.toStrictEqual({ kind: "cancelled" });
    expect(form.name).toBe("draft");
  });

  it("settles transform exceptions as preparation failure without dispatch", async () => {
    const visits = controlled();
    const form = create();
    form.transform(() => {
      throw new Error("bad transform");
    });
    await expect(form.submit()).resolves.toStrictEqual({
      kind: "failure",
      failure: { status: null, category: "preparation" },
    });
    expect(visits).toHaveLength(0);
    expect(form.processing).toBeFalsy();
    expect(form.failure?.category).toBe("preparation");
  });

  it("preserves the endpoint-bound compile-time model contract", () => {
    const check = () => {
      const json = useForm(mutation, { name: "ok" });
      // @ts-expect-error JSON writes cannot accept visit options.
      json.submit({ preserveScroll: true });
      // @ts-expect-error JSON fields come from the endpoint, not initial values.
      useForm(mutation, { name: 42 });
      const form = create();
      form.name = "ok";
      form.note = "optional";
      form.cover = new File([], "ok");
      // @ts-expect-error A seeded optional field keeps its complete generated type.
      form.note = 123;
      // @ts-expect-error Required body fields cannot be omitted.
      useForm(target, {});
      // @ts-expect-error Unknown initial fields are not payload fields.
      useForm(target, { name: "ok", typo: true });

      const reserved: Target<
        Endpoint<
          undefined,
          undefined,
          { name: string; bind: string },
          undefined,
          "form",
          "patch",
          false
        >
      > = {
        ...target,
        endpoint: { ...endpoint, __types: undefined },
      };

      // @ts-expect-error Helper collisions are reserved even when present in the DTO.
      useForm(reserved, { name: "ok", bind: "bad" });
      // @ts-expect-error Transform output must satisfy the endpoint body.
      form.transform(() => ({ name: 123 }));
      // @ts-expect-error Missing field errors are rejected.
      form.setError({ typo: "wrong" });
      // @ts-expect-error Row fields must match the endpoint body.
      form.clearErrors("rows.0.typo");
      // @ts-expect-error Array paths require a numeric index.
      form.clearErrors("rows.email");
      // @ts-expect-error Only seeded fields can be reset.
      form.reset("rows");
      // @ts-expect-error Combined reset and clear still requires seeded fields.
      form.resetAndClearErrors("rows");
      // @ts-expect-error Defaults cannot add an unseeded array.
      form.defaults("rows", []);
      // @ts-expect-error Reset keys are typed.
      form.reset("typo");
      // @ts-expect-error Defaults values are typed.
      form.defaults("name", 123);
      // @ts-expect-error Destination is not a submit option.
      form.submit({ method: "delete" });
      // @ts-expect-error Unseeded optional fields are not editable model fields.
      useForm(target, { name: "ok" }).cover = null;
    };

    expect(check).toBeTypeOf("function");
  });
});
