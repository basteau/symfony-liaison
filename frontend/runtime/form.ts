/* oxlint-disable anti-slop/no-chained-type-assertions -- Internal type erasure bridges generated DTOs and the original Inertia reactive form; public signatures retain the precise fields. */
import type {
  FormDataKeys,
  FormDataValues,
  UseFormSubmitOptions,
} from "@inertiajs/core";
import { useForm as inertiaForm } from "@inertiajs/vue3";
import type { InertiaFormProps } from "@inertiajs/vue3";
import { reactive, shallowRef, toRef } from "vue";

import type { Endpoint, WriteEndpoint } from "./endpoint.js";
import type { Failure, Validation } from "./json.js";
import { useRouter } from "./routing.js";
import type { RouteArgs, Wire } from "./routing.js";

type Body<E extends Endpoint> = Wire<E>["body"] extends undefined
  ? Record<string, never>
  : Wire<E>["body"];

type Fields<E extends Endpoint, Initial> = Pick<
  Body<E>,
  Extract<keyof Initial, keyof Body<E>>
>;

/** Methods return nothing: chaining would expose Inertia's unbound submit methods. */
type State<T extends object, Input> = Pick<
  InertiaFormProps<T>,
  | "isDirty"
  | "hasErrors"
  | "processing"
  | "progress"
  | "wasSuccessful"
  | "recentlySuccessful"
  | "data"
  | "cancel"
> & {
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

type Options<T> = Omit<UseFormSubmitOptions, "onError" | "method" | "url"> & {
  onError?: (errors: Validation<T>) => void | Promise<void>;
};

type Bound<E extends Endpoint, T extends object> = T &
  State<T, Body<E>> & {
    errors: Validation<Body<E>>;
    failure: Failure | undefined;
    submit: (...args: RouteArgs<E, Options<Body<E>>>) => void;
  };

type Reserved = keyof InertiaFormProps<object> | "failure";

export const useForm = <
  E extends WriteEndpoint<"form">,
  Initial extends Body<NoInfer<E>>,
>(
  endpoint: E,
  initial: Initial &
    Record<
      | Extract<keyof Initial, Reserved>
      | Exclude<keyof Initial, keyof Body<NoInfer<E>>>,
      never
    >
): Bound<E, Fields<E, Initial>> => {
  const { path } = useRouter();
  // SAFETY: Generated mapped body fields are form values; the signature rejects reserved and unknown keys.
  const form = inertiaForm<object>(initial);
  const failure = shallowRef<Failure>();

  const submit = (...args: RouteArgs<E, Options<Body<E>>>) => {
    if (form.processing) {
      return;
    }

    // SAFETY: A redirecting form can only map a body. Visit options never enter the URL.
    const params = (endpoint.variables.length ? [args[0]] : []) as RouteArgs<E>;
    const url = path(endpoint, ...params);

    // SAFETY: Generated variables, not input keys, select the options position.
    const options = {
      ...(args[endpoint.variables.length ? 1 : 0] as Options<Body<E>>),
    };

    for (const key of ["method", "url", "data"]) {
      Reflect.deleteProperty(options, key);
    }

    form.submit(
      { method: endpoint.method, url },
      {
        ...options,
        onStart(visit) {
          failure.value = undefined;

          return options.onStart?.(visit);
        },
        onError() {
          // SAFETY: Inertia receives Symfony's mapped field errors for this endpoint.
          return options.onError?.(form.errors as Validation<Body<E>>);
        },
        onHttpException(response) {
          failure.value = { status: response.status };

          return options.onHttpException?.(response);
        },
        onNetworkError(error) {
          failure.value = { status: null };

          return options.onNetworkError?.(error);
        },
      }
    );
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
    processing: toRef(form, "processing"),
    progress: toRef(form, "progress"),
    wasSuccessful: toRef(form, "wasSuccessful"),
    recentlySuccessful: toRef(form, "recentlySuccessful"),
    errors: toRef(form, "errors"),
    failure,
    data: form.data.bind(form),
    reset(...fields: FormDataKeys<object>[]) {
      form.reset(...fields);
    },
    clearErrors(...fields: FormDataKeys<object>[]) {
      form.clearErrors(...fields);
    },
    resetAndClearErrors: form.resetAndClearErrors.bind(form),
    setError: form.setError.bind(form),
    defaults: form.defaults.bind(form),
    transform: form.transform.bind(form),
    cancel: form.cancel.bind(form),
    submit,
  };

  // SAFETY: The reactive view unwraps refs to the original form; only seeded fields are exposed.
  return reactive(view) as unknown as Bound<E, Fields<E, Initial>>;
};
