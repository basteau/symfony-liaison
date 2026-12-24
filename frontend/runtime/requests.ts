import type { HttpRequestConfig } from "@inertiajs/core";
import { onMounted, shallowRef, toValue, watch } from "vue";
import type { MaybeRefOrGetter, ShallowRef } from "vue";

import type { Endpoint, Target, WriteEndpoint } from "./endpoint.js";
import { requestJson } from "./json.js";
import type { Failure, Validation } from "./json.js";
import type { Wire } from "./routing.js";

type QueryEndpoint = Endpoint & {
  readonly capability: "query";
  readonly method: "get";
};

interface QueryOptions {
  enabled?: MaybeRefOrGetter<boolean>;
  debounce?: number;
}

interface RequestState<Result, Input> {
  data: ShallowRef<Result | undefined>;
  errors: ShallowRef<Validation<Input>>;
  failure: ShallowRef<Failure | undefined>;
  isLoading: ShallowRef<boolean>;
}

/** Failures stay in the errors and failure refs, so `ok` only tells whether data arrived. */
export type Outcome<Result> =
  | { ok: true; data: Result }
  | { ok: false; data?: undefined };

const createRequest = <Result, Input>() => {
  const state: RequestState<Result, Input> = {
    data: shallowRef<Result>(),
    errors: shallowRef<Validation<Input>>({}),
    failure: shallowRef<Failure>(),
    isLoading: shallowRef(false),
  };

  const clearResult = () => {
    state.data.value = undefined;
    state.errors.value = {};
    state.failure.value = undefined;
  };

  const send = async (config: HttpRequestConfig): Promise<Outcome<Result>> => {
    state.isLoading.value = true;

    try {
      const result = await requestJson<Result, Input>(config);

      // An HTTP adapter may settle even after the query has changed.
      if (config.signal?.aborted || result.kind === "cancelled") {
        return { ok: false };
      }

      // Keep the previous result on screen until this one replaces it.
      clearResult();

      if (result.kind === "success") {
        state.data.value = result.data;

        return { ok: true, data: result.data };
      }

      if (result.kind === "validation") {
        state.errors.value = result.errors;
      } else {
        state.failure.value = result.failure;
      }

      return { ok: false };
    } finally {
      if (!config.signal?.aborted) {
        state.isLoading.value = false;
      }
    }
  };

  return { state, clearResult, send };
};

const idle = (): Promise<{ ok: false }> => Promise.resolve({ ok: false });

export const useQuery = <E extends QueryEndpoint>(
  target: Target<E> | (() => Target<E>),
  options: QueryOptions = {}
) => {
  const { state, clearResult, send } = createRequest<
    Wire<E>["result"],
    Wire<E>["query"]
  >();

  let refetch: () => ReturnType<typeof send> = idle;

  // Vue stops this watcher on unmount and runs it once when several inputs change together.
  onMounted(() => {
    watch(
      () =>
        toValue(options?.enabled) === false ? undefined : toValue(target).url,
      (url, _, cleanup) => {
        if (url === undefined) {
          clearResult();

          return;
        }

        const controller = new AbortController();
        let pending: ReturnType<typeof send> | undefined;
        let timer: ReturnType<typeof setTimeout> | undefined;

        refetch = () => {
          clearTimeout(timer);
          pending ??= send({
            method: "get",
            url,
            signal: controller.signal,
          }).finally(() => {
            pending = undefined;
          });

          return pending;
        };

        cleanup(() => {
          clearTimeout(timer);
          controller.abort();
          refetch = idle;
          state.isLoading.value = false;
        });

        const delay = options?.debounce ?? 0;

        if (delay > 0) {
          state.isLoading.value = true;
          timer = setTimeout(() => {
            void refetch();
          }, delay);
        } else {
          void refetch();
        }
      },
      { immediate: true }
    );
  });

  return { ...state, refetch: () => refetch() };
};

export const useMutation = <E extends WriteEndpoint<"mutation">>(
  target: Target<E> | (() => Target<E>)
) => {
  type Body = Wire<E>["body"];

  const { state, send } = createRequest<Wire<E>["result"], Body>();

  const mutate = async (
    ...[body]: [Body] extends [undefined] ? [body?: never] : [body: Body]
  ): Promise<Outcome<Wire<E>["result"]>> => {
    if (state.isLoading.value) {
      return { ok: false };
    }

    const { method, url } = toValue(target);

    return await send({
      method,
      url,
      data: body ?? {},
      headers: { "Content-Type": "application/json" },
    });
  };

  return { ...state, mutate };
};
