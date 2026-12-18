import type { QueryValue } from "@symfony/ux-router";
import { onMounted, onScopeDispose, shallowRef, toValue, watch } from "vue";
import type { MaybeRefOrGetter, ShallowRef } from "vue";

import type { Endpoint } from "./endpoint.js";
import { requestJson } from "./json.js";
import type { Failure, Validation } from "./json.js";
import { useRouter } from "./routing.js";
import type { RouteArgs, Wire } from "./routing.js";
import { writeProof } from "./write-proof.js";

type QueryEndpoint = Endpoint<
  unknown,
  unknown,
  unknown,
  unknown,
  "query",
  "get"
>;

type MutationEndpoint = Endpoint<
  unknown,
  unknown,
  unknown,
  unknown,
  "mutation",
  "post" | "put" | "patch" | "delete"
>;

type InputOption<K extends string, T> = [T] extends [undefined]
  ? { [P in K]?: never }
  : Record<never, never> extends T
    ? { [P in K]?: MaybeRefOrGetter<T> }
    : undefined extends T
      ? { [P in K]?: MaybeRefOrGetter<T> }
      : { [P in K]: MaybeRefOrGetter<T> };

export type Inputs<E extends Endpoint> = InputOption<
  "params",
  Wire<E>["params"]
> &
  ([Wire<E>["query"]] extends [undefined]
    ? { query?: MaybeRefOrGetter<Record<string, QueryValue>> }
    : undefined extends Wire<E>["query"]
      ? { query?: MaybeRefOrGetter<Wire<E>["query"]> }
      : { query: MaybeRefOrGetter<Wire<E>["query"]> });

type QueryOptions<E extends Endpoint> = Inputs<E> & {
  enabled?: MaybeRefOrGetter<boolean>;
  debounce?: number;
};

type OptionArgs<O> =
  Record<never, never> extends O ? [options?: O] : [options: O];

interface RequestState<Result, Input> {
  data: ShallowRef<Result | undefined>;
  errors: ShallowRef<Validation<Input>>;
  failure: ShallowRef<Failure | undefined>;
  isLoading: ShallowRef<boolean>;
}

type QueryState<E extends Endpoint> = RequestState<
  Wire<E>["result"],
  Wire<E>["query"]
> & { refetch: () => Promise<Wire<E>["result"] | undefined> };

type MutationState<E extends Endpoint> = RequestState<
  Wire<E>["result"],
  Wire<E>["body"]
> & {
  mutate: (
    ...args: [Wire<E>["body"]] extends [undefined]
      ? [body?: never]
      : [body: Wire<E>["body"]]
  ) => Promise<Wire<E>["result"] | undefined>;
};

const requestUrl = <E extends Endpoint>(
  path: ReturnType<typeof useRouter>["path"],
  endpoint: E,
  inputs?: Inputs<E>
) => {
  const params = toValue(inputs?.params);
  const query = toValue(inputs?.query);

  // SAFETY: Inputs enforces endpoint-required parameters and query; metadata determines their positions.
  const args = (
    endpoint.variables.length ? [params, { query }] : [{ query }]
  ) as RouteArgs<E>;

  return path(endpoint, ...args);
};

export const useQuery = <E extends QueryEndpoint>(
  endpoint: E,
  ...[options]: OptionArgs<QueryOptions<NoInfer<E>>>
): QueryState<E> => {
  const { path } = useRouter();

  type Result = Wire<E>["result"];

  type Input = Wire<E>["query"];

  const data = shallowRef<Result>();
  const errors = shallowRef<Validation<Input>>({});
  const failure = shallowRef<Failure>();
  const isLoading = shallowRef(false);
  const mounted = shallowRef(false);
  let revision = 0;
  let timer: ReturnType<typeof setTimeout> | undefined;
  let controller: AbortController | undefined;
  let pending: Promise<Result | undefined> | undefined;
  let currentUrl: string | undefined;

  const invalidate = () => {
    revision += 1;
    clearTimeout(timer);
    timer = undefined;
    controller?.abort();
    controller = undefined;
    pending = undefined;
    isLoading.value = false;
  };

  const clear = () => {
    data.value = undefined;
    errors.value = {};
    failure.value = undefined;
  };

  const start = (): Promise<Result | undefined> => {
    clearTimeout(timer);
    timer = undefined;

    if (!mounted.value || currentUrl === undefined) {
      return Promise.resolve(undefined);
    }

    if (pending) {
      return pending;
    }

    const identity = revision;
    const active = () => mounted.value && identity === revision;
    controller = new AbortController();
    const { signal } = controller;
    const url = currentUrl;
    clear();
    isLoading.value = true;
    pending = (async () => {
      try {
        const result = await requestJson<Result, Input>({
          method: "get",
          url,
          signal,
        });

        if (!active()) {
          return;
        }

        if (result.kind === "success") {
          data.value = result.data;

          return result.data;
        }

        if (result.kind === "validation") {
          errors.value = result.errors;
        }

        if (result.kind === "failure") {
          failure.value = result.failure;
        }
      } finally {
        if (active()) {
          isLoading.value = false;
          pending = undefined;
        }
      }
    })();

    return pending;
  };

  // One watcher owns both the next timer and the current transport identity.
  const stop = watch(
    () => {
      if (!mounted.value || !(toValue(options?.enabled) ?? true)) {
        return;
      }

      return requestUrl(path, endpoint, options);
    },
    (url, _, cleanup) => {
      clear();
      currentUrl = url;
      cleanup(invalidate);

      if (url === undefined) {
        return;
      }

      const delay = options?.debounce ?? 0;

      if (delay > 0) {
        timer = setTimeout(() => {
          void start();
        }, delay);
      } else {
        void start();
      }
    },
    { flush: "sync" }
  );

  onMounted(() => {
    mounted.value = true;
  });
  onScopeDispose(() => {
    mounted.value = false;
    stop();
    clear();
    currentUrl = undefined;
  });

  return { data, errors, failure, isLoading, refetch: start };
};

export const useMutation = <E extends MutationEndpoint>(
  endpoint: E,
  ...[options]: OptionArgs<Inputs<NoInfer<E>>>
): MutationState<E> => {
  const { path } = useRouter();

  type Body = Wire<E>["body"];

  type Result = Wire<E>["result"];

  const data = shallowRef<Result>();
  const errors = shallowRef<Validation<Body>>({});
  const failure = shallowRef<Failure>();
  const isLoading = shallowRef(false);

  const mutate = async (
    ...[body]: [Body] extends [undefined] ? [body?: never] : [body: Body]
  ): Promise<Result | undefined> => {
    if (isLoading.value) {
      return;
    }

    const url = requestUrl(path, endpoint, options);
    const proof = writeProof(url);
    isLoading.value = true;
    errors.value = {};
    failure.value = undefined;
    data.value = undefined;

    try {
      proof.start?.();

      const result = await requestJson<Result, Body>({
        method: endpoint.method,
        url,
        data: body ?? {},
        headers: { "Content-Type": "application/json", ...proof.headers },
      });

      if (result.kind === "success") {
        data.value = result.data;

        return result.data;
      }

      if (result.kind === "validation") {
        errors.value = result.errors;
      }

      if (result.kind === "failure") {
        failure.value = result.failure;
      }
    } finally {
      proof.clear?.();
      isLoading.value = false;
    }
  };

  return { data, errors, failure, isLoading, mutate };
};
