import type {
  FormDataType,
  UseFormSubmitOptions,
  UseHttpSubmitOptions,
} from "@inertiajs/core";
import { useForm, useHttp } from "@inertiajs/vue3";
import { computed, shallowRef } from "vue";
import type { ComputedRef, ShallowRef } from "vue";

type WriteMethod = "post" | "put" | "patch" | "delete";

type Route<P> = string | ((params: P) => string);

type Args<P, Options> = [P] extends [undefined]
  ? [options?: Options]
  : [params: P, options?: Options];

type WithFormError<T> = T & { errors: { _form?: string } };

type Form<T extends FormDataType<T>> = ReturnType<typeof useForm<T>>;

interface Action<T extends FormDataType<T>, P> {
  form: WithFormError<Form<T>>;
  submit: (...args: Args<P, UseFormSubmitOptions>) => void;
}

interface RequestBinding<T extends FormDataType<T>, R, P> {
  http: WithFormError<ReturnType<typeof useHttp<T, R>>>;
  data: ComputedRef<R | undefined>;
  failure: ShallowRef<{ status: number | null } | undefined>;
  /** Clear data, validation errors and failure without changing inputs or cancelling a request. */
  clearResult: () => void;
  execute: (
    ...args: Args<P, UseHttpSubmitOptions<R, T>>
  ) => Promise<R | undefined>;
}

const withFormError = <T>(instance: T) =>
  // SAFETY: The server adds a string at errors._form only for pathless violations.
  instance as WithFormError<T>;

const isStaticRoute = <P>(route: Route<P>): route is string =>
  typeof route === "string";

const destination = <P, Options>(route: Route<P>, args: Args<P, Options>) => {
  if (isStaticRoute(route)) {
    // SAFETY: Fixed URLs have no path parameters, so the first argument is options.
    return { url: route, options: args[0] as Options | undefined };
  }

  // SAFETY: Generated URL callbacks always take path parameters first.
  return { url: route(args[0] as P), options: args[1] };
};

const writeProof = (url: string) => {
  if (new URL(url, document.baseURI).origin !== window.location.origin) {
    throw new Error("Liaison writes require a same-origin URL.");
  }

  const marker = document.querySelector<HTMLMetaElement>(
    'meta[name="liaison-csrf"]'
  );

  if (!marker?.content) {
    throw new Error("The Twig shell is missing the liaison-csrf meta tag.");
  }

  const name = marker.content;

  if (marker.dataset?.doubleSubmit === undefined) {
    return { headers: { "X-CSRF-Token": name } };
  }

  // Symfony's stateless CSRF recipe uses a distinct cookie per concurrent write.
  const nonce = btoa(
    String.fromCodePoint(...crypto.getRandomValues(new Uint8Array(18)))
  );

  const secure = window.location.protocol === "https:";
  const cookie = `${(secure ? "__Host-" : "") + name}_${nonce}`;
  const attributes = `Path=/; SameSite=Strict${secure ? "; Secure" : ""}`;

  const setCookie = (value: string, seconds: number) => {
    // oxlint-disable-next-line unicorn/no-document-cookie -- Symfony needs the cookie synchronously before the Inertia visit.
    document.cookie = `${cookie}=${value}; ${attributes}; Max-Age=${seconds}`;
  };

  setCookie(name, 120);

  return {
    headers: { "X-CSRF-Token": nonce, [name]: nonce },
    clear() {
      setCookie("", 0);
    },
  };
};

export const useAction = <
  Input extends FormDataType<Input>,
  Params = undefined,
>(
  initial: Input,
  method: WriteMethod,
  route: Route<Params>
): Action<Input, Params> => {
  const form = useForm<Input>(initial);

  const submit = (...args: Args<Params, UseFormSubmitOptions>) => {
    const { url, options } = destination<Params, UseFormSubmitOptions>(
      route,
      args
    );

    const proof = writeProof(url);

    const visit: UseFormSubmitOptions = {
      ...options,
      headers: { ...options?.headers, ...proof.headers },
    };

    if (proof.clear) {
      visit.onFinish = (result) => {
        proof.clear?.();

        return options?.onFinish?.(result);
      };
    }

    form.submit({ method, url }, visit);
  };

  return { form: withFormError(form), submit };
};

export const useRequest = <
  Input extends FormDataType<Input>,
  Result,
  Params = undefined,
>(
  initial: Input,
  method: "get" | WriteMethod,
  route: Route<Params>
): RequestBinding<Input, Result, Params> => {
  const http = useHttp<Input, Result>(initial);
  const data = computed(() => http.response ?? undefined);
  const failure = shallowRef<{ status: number | null }>();

  type Options = UseHttpSubmitOptions<Result, Input>;

  const clearResult = () => {
    http.response = null;
    http.clearErrors();
    failure.value = undefined;
  };

  const execute = async (
    ...args: Args<Params, Options>
  ): Promise<Result | undefined> => {
    const { url, options } = destination<Params, Options>(route, args);

    // Inertia rejects a cancelled onBefore without calling onCancel.
    if (options?.onBefore?.() === false) {
      return;
    }

    const proof = method === "get" ? undefined : writeProof(url);
    const headers = { ...options?.headers, ...proof?.headers };

    clearResult();

    let handled = false;

    try {
      return await http[method](url, {
        ...options,
        onBefore: undefined,
        onFinish: undefined,
        headers,
        onCancel() {
          options?.onCancel?.();
          handled = true;
        },
        onHttpException(response) {
          options?.onHttpException?.(response);
          failure.value = { status: response.status };
          handled = true;
        },
        onNetworkError(error) {
          // A throwing success callback is an application error.
          if (!http.wasSuccessful) {
            options?.onNetworkError?.(error);
            failure.value = { status: null };
            handled = true;
          }
        },
      });
    } catch (error) {
      if (!handled) {
        throw error;
      }
    } finally {
      proof?.clear?.();
      options?.onFinish?.();
    }
  };

  return { http: withFormError(http), data, failure, clearResult, execute };
};
