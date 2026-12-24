/* oxlint-disable anti-slop/no-chained-type-assertions, anti-slop/no-runtime-typeof, promise/prefer-await-to-callbacks -- Internal type erasure bridges the generated DTO and Inertia store; getters and transforms are intentional public callbacks. */
import type { FormDataKeys, FormDataValues } from "@inertiajs/core";
import { config } from "@inertiajs/core";
import { useForm as inertiaForm } from "@inertiajs/vue3";
import type { InertiaFormProps } from "@inertiajs/vue3";
import { cloneDeep, isEqual } from "es-toolkit";
import {
  computed,
  getCurrentScope,
  onScopeDispose,
  reactive,
  toRef,
} from "vue";

import type { Endpoint } from "./endpoint.js";
import type { Validation } from "./json.js";
import { createSubmission } from "./submission.js";
import type {
  FormBody as Body,
  FormEndpoint,
  FormTarget,
  SubmissionFailure,
  SubmissionOptions,
  SubmissionResult,
  SubmitArgs,
} from "./submission.js";

type Fields<E extends Endpoint, Initial> = Pick<
  Body<E>,
  Extract<keyof Initial, keyof Body<E>>
>;

/** Methods return nothing: chaining would expose Inertia's unbound submit methods. */
type State<T extends object, Input> = Pick<
  InertiaFormProps<T>,
  | "isDirty"
  | "hasErrors"
  | "progress"
  | "wasSuccessful"
  | "recentlySuccessful"
  | "data"
  | "cancel"
> & {
  readonly processing: boolean;
  reset: (...fields: FormDataKeys<T>[]) => void;
  clearErrors: (...fields: (FormDataKeys<T> | "_form")[]) => void;
  resetAndClearErrors: (...fields: FormDataKeys<T>[]) => void;
  setError: (errors: Validation<Input>) => void;
  /** Without arguments, the current values become the defaults. */
  defaults: {
    (fields?: Partial<T>): void;
    <K extends FormDataKeys<T>>(field: K, value: FormDataValues<T, K>): void;
  };
  /** Change the submitted body, for example to trim or combine fields. */
  transform: (callback: (data: T) => Input) => void;
};

type Bound<E extends FormEndpoint, T extends object> = T &
  State<T, Body<E>> & {
    errors: Validation<Body<E>>;
    readonly failure: SubmissionFailure | undefined;
    submit: (...args: SubmitArgs<E>) => Promise<SubmissionResult<E>>;
    readonly bind: {
      readonly action: string;
      readonly method: "post";
      readonly onSubmit: (event: Event) => void;
    };
  };

type Reserved = keyof InertiaFormProps<object> | "failure" | "bind";

export const useForm = <
  E extends FormEndpoint,
  Initial extends Body<NoInfer<E>>,
>(
  target: FormTarget<E>,
  initial: Initial &
    Record<
      | Extract<keyof Initial, Reserved>
      | Exclude<keyof Initial, keyof Body<NoInfer<E>>>,
      never
    >
): Bound<E, Fields<E, Initial>> => {
  // SAFETY: Generated mapped body fields are form values; the signature rejects reserved and unknown keys.
  const form = inertiaForm<object>(initial);

  type Model = Fields<E, Initial>;

  let transform: ((data: Model) => Body<E>) | undefined;
  // SAFETY: Public overloads check defaults arguments; this only forwards them to the original store.
  const setDefaults = form.defaults.bind(form) as (...args: unknown[]) => void;
  let recent: ReturnType<typeof setTimeout> | undefined;
  let defaultsVersion = 0;

  if (getCurrentScope()) {
    onScopeDispose(() => clearTimeout(recent));
  }

  const defaults = (...args: unknown[]) => {
    defaultsVersion += 1;
    setDefaults(...args);
  };

  const submission = createSubmission<E>(target, {
    success() {
      form.clearErrors();
      form.wasSuccessful = true;
      form.recentlySuccessful = true;
      recent = setTimeout(() => {
        form.recentlySuccessful = false;
      }, config.get("form.recentlySuccessfulDuration"));
    },
    invalid(errors) {
      form.clearErrors();
      form.setError(errors);
    },
  });

  const submit = async (
    options: SubmissionOptions<Body<E>> = {}
  ): Promise<SubmissionResult<E>> => {
    const version = defaultsVersion;
    let submitted: Model | undefined;

    const prepare = () => {
      clearTimeout(recent);
      form.progress = null;
      form.wasSuccessful = false;
      form.recentlySuccessful = false;

      // SAFETY: Inertia data() returns exactly the seeded fields.
      const draft = form.data() as Model;

      // oxlint-disable-next-line unicorn/prefer-structured-clone -- Nested Vue proxies cannot be structured-cloned.
      submitted = cloneDeep(draft);

      if (transform) {
        // oxlint-disable-next-line unicorn/prefer-structured-clone -- Isolate mutating transforms from both the reactive draft and reset values.
        return transform(cloneDeep(draft));
      }

      // SAFETY: The seeded model includes every required input.
      return submitted as Body<E>;
    };

    const result = await submission.send(prepare, {
      ...options,
      onProgress(progress) {
        form.progress = progress ?? null;

        return options.onProgress?.(progress);
      },
    });

    if (!submission.processing) {
      form.progress = null;
    }

    if (result.kind === "success" && submitted && version === defaultsVersion) {
      form.defaults(submitted);
      form.isDirty = !isEqual(form.data(), submitted);
    }

    return result;
  };

  const view = {
    ...Object.fromEntries(
      Object.keys(initial).map((key) => [
        key,
        // SAFETY: Inertia initializes each own key in the supplied data on its reactive form.
        toRef(form, key as keyof typeof form),
      ])
    ),
    isDirty: toRef(form, "isDirty"),
    hasErrors: toRef(form, "hasErrors"),
    processing: computed(() => submission.processing),
    progress: toRef(form, "progress"),
    wasSuccessful: toRef(form, "wasSuccessful"),
    recentlySuccessful: toRef(form, "recentlySuccessful"),
    errors: toRef(form, "errors"),
    failure: computed(() => submission.failure),
    data: form.data.bind(form),
    reset(...fields: FormDataKeys<object>[]) {
      form.reset(...fields);
    },
    clearErrors(...fields: FormDataKeys<object>[]) {
      form.clearErrors(...fields);
    },
    resetAndClearErrors(...fields: FormDataKeys<object>[]) {
      form.resetAndClearErrors(...fields);
    },
    setError(errors: Validation<Body<E>>) {
      form.setError(errors);
    },
    defaults,
    transform(callback: typeof transform) {
      transform = callback;
    },
    cancel: submission.cancel,
    submit,
    bind: computed(() => ({
      action: (typeof target === "function" ? target() : target).url,
      method: "post" as const,
      onSubmit(event: Event) {
        event.preventDefault();
        void submit();
      },
    })),
  };

  // SAFETY: The reactive view unwraps refs to the original form; only seeded fields are exposed.
  return reactive(view) as unknown as Bound<E, Fields<E, Initial>>;
};
