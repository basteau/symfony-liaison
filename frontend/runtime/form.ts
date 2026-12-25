import { cloneDeepWith, isEqual } from "es-toolkit";
import { computed, reactive, shallowRef, watch } from "vue";
import type { ComponentPublicInstance } from "vue";

import type { Narrow, Target, Wire } from "./endpoint.js";
import type { Validation } from "./json.js";
import { useSubmission } from "./submission.js";
import type { FormEndpoint, VisitOptions } from "./submission.js";

type Body<E extends FormEndpoint> = Exclude<Wire<E>["body"], undefined>;

type ObjectBody<T> = [T] extends [never]
  ? never
  : [T] extends [object]
    ? Extract<T, readonly unknown[]> extends never
      ? unknown
      : never
    : never;

type Upload = File | null | File[];

type FileKeys<T> = {
  [K in keyof T]-?: Exclude<T[K], undefined> extends Upload
    ? File | null extends T[K]
      ? K
      : File[] extends T[K]
        ? K
        : never
    : never;
}[keyof T] &
  string;

type Fields<T> = Omit<T, FileKeys<T>> & {
  [K in FileKeys<T>]: T[K] extends File[] | undefined ? File[] : File | null;
};

type Initial<T> = Omit<T, FileKeys<T>> & Partial<Pick<Fields<T>, FileKeys<T>>>;

// oxlint-disable-next-line anti-slop/no-unsafe-dictionary-type -- Generated DTO values are opaque to the clone operation.
const snapshot = (values: Record<string, unknown>) =>
  cloneDeepWith(values, (value) =>
    // oxlint-disable-next-line anti-slop/no-runtime-typeof -- File is not available in every SSR runtime.
    typeof File !== "undefined" && value instanceof File ? value : undefined
  );

const files = (value: Upload) => {
  if (Array.isArray(value)) {
    return value;
  }

  return value ? [value] : [];
};

const sameFiles = (left: File[], right: FileList | File[]) =>
  left.length === right.length &&
  left.every((file, index) => file === right[index]);

const bindFile = (
  fields: Record<string, Upload>,
  key: string,
  multiple: boolean
) => {
  let input: HTMLInputElement | null = null;

  const sync = () => {
    if (!input) {
      return;
    }

    const selected = files(fields[key]);

    if (sameFiles(selected, input.files ?? [])) {
      return;
    }

    if (selected.length === 0) {
      input.value = "";

      return;
    }

    const transfer = new DataTransfer();

    for (const file of selected) {
      transfer.items.add(file);
    }

    input.files = transfer.files;
  };

  watch(() => fields[key], sync, { deep: true, flush: "post" });

  return {
    type: "file" as const,
    name: multiple ? `${key}[]` : key,
    multiple,
    onChange(event: Event) {
      // SAFETY: This binding is for a native file input.
      const element = event.target as HTMLInputElement;
      const selected = [...(element.files ?? [])];
      fields[key] = multiple ? selected : (selected[0] ?? null);
    },
    ref(element: Element | ComponentPublicInstance | null) {
      // SAFETY: Vue passes the bound native file input, or null at unmount.
      input = element as HTMLInputElement | null;
      sync();
    },
  };
};

export const useForm = <E extends FormEndpoint>(
  target: Target<E> & Narrow<E> & ObjectBody<Body<E>>,
  initial: Initial<Body<NoInfer<E>>>
) => {
  const submission = useSubmission<E>(target);
  const uploads = Object.entries(target.endpoint.uploads ?? {});

  const empty = Object.fromEntries(
    uploads.map(([key, multiple]) => [key, multiple ? [] : null])
  );

  const fields = reactive(snapshot({ ...initial }));

  for (const [key, multiple] of uploads) {
    fields[key] ??= multiple ? [] : null;
  }

  const baseline = shallowRef(snapshot({ ...fields, ...empty }));
  const dirty = computed(() => !isEqual(fields, baseline.value));
  const errors = shallowRef<Validation<Body<E>>>({});
  // SAFETY: Generated upload metadata lists only the top-level file fields.
  const selections = fields as Record<string, Upload>;

  const bindings = Object.fromEntries(
    uploads.map(([key, multiple]) => [key, bindFile(selections, key, multiple)])
  );

  const submit = async (
    ...args: E["kind"] extends "redirect" ? [options?: VisitOptions] : []
  ) => {
    const previous = baseline.value;
    const sent = snapshot(fields);
    const payload = [sent, ...args];

    // SAFETY: ObjectBody requires a mapped payload and args matches its transport.
    const result = await submission.send(
      ...(payload as Parameters<typeof submission.send>)
    );

    if (result.kind === "invalid") {
      errors.value = Object.fromEntries(
        Object.entries(result.errors).map(([path, messages]) => [
          path,
          Array.isArray(messages) ? messages[0] : messages,
        ])
      );
    } else if (result.kind === "success") {
      errors.value = {};

      if (baseline.value === previous) {
        baseline.value = snapshot({ ...sent, ...empty });
      }

      for (const [key, multiple] of uploads) {
        // SAFETY: The snapshot has the same upload keys as the live draft.
        if (sameFiles(files(selections[key]), files(sent[key] as Upload))) {
          selections[key] = multiple ? [] : null;
        }
      }
    }

    return result;
  };

  return {
    // SAFETY: The initial values supply all required fields except uploads, initialized above.
    fields: fields as Fields<Body<E>>,
    file: (key: FileKeys<Body<E>>) => bindings[key],
    get isDirty() {
      return dirty.value;
    },
    get errors() {
      return errors.value;
    },
    clearErrors(...paths: (keyof Validation<Body<E>>)[]) {
      const remaining = { ...errors.value };

      for (const path of paths) {
        Reflect.deleteProperty(remaining, path);
      }

      errors.value = paths.length ? remaining : {};
    },
    defaults() {
      baseline.value = snapshot({ ...fields, ...empty });
    },
    reset() {
      for (const key of Object.keys(fields)) {
        if (!Object.hasOwn(baseline.value, key)) {
          Reflect.deleteProperty(fields, key);
        }
      }

      Object.assign(fields, snapshot(baseline.value));
    },
    submit,
    get processing() {
      return submission.processing;
    },
    get progress() {
      return submission.progress;
    },
    get failure() {
      return submission.failure;
    },
    cancel: submission.cancel,
  };
};
