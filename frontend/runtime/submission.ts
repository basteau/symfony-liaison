/* oxlint-disable anti-slop/no-runtime-typeof, promise/prefer-await-to-callbacks -- Adapt inertia visit callbacks and getter destinations. */
import { HttpNetworkError, router } from "@inertiajs/core";
import type {
  CancelToken,
  HttpProgressEvent,
  RequestPayload,
} from "@inertiajs/core";
import { onScopeDispose, shallowRef, toValue, watch } from "vue";

import type { Narrow, Target, Wire, WriteEndpoint } from "./endpoint.js";
import {
  assertOrigin,
  encodeBody,
  executeJson,
  RequestError,
  responseHeaders,
} from "./json.js";
import type { Validation } from "./json.js";

export type FormEndpoint = WriteEndpoint<"redirect" | "mutation">;

export interface VisitOptions {
  preserveScroll?: boolean;
  preserveState?: boolean;
  replace?: boolean;
  invalidateCacheTags?: string | string[];
}

export type Failure =
  | { category: "http"; status: number; headers: Pick<Headers, "get"> }
  | { category: "protocol"; status: number | null }
  | { category: "preparation" | "network"; status: null };

type Success<E extends FormEndpoint> =
  E extends WriteEndpoint<"mutation">
    ? { kind: "success"; data: Wire<E>["result"] }
    : { kind: "success" };

export type SubmissionResult<E extends FormEndpoint> =
  | Success<E>
  | { kind: "invalid"; errors: Validation<Wire<E>["body"]> }
  | { kind: "failure"; failure: Failure }
  | { kind: "cancelled" };

type SendArgs<E extends FormEndpoint> = [
  ...([Wire<E>["body"]] extends [undefined] ? [] : [body: Wire<E>["body"]]),
  ...(E["kind"] extends "redirect" ? [options?: VisitOptions] : []),
];

export const useSubmission = <E extends FormEndpoint>(
  target: (Target<E> | (() => Target<E>)) & Narrow<E>
) => {
  const action = toValue(target).endpoint;

  const sameAction = ({ endpoint, method }: Target<E>) =>
    endpoint.name === action.name &&
    endpoint.kind === action.kind &&
    method === action.method;

  // Publish each transition once, including to synchronous watchers.
  const state = shallowRef<{
    cancel?: () => void;
    progress?: number;
    failure?: Failure;
  }>({});

  let disposed = false;
  const cancel = () => state.value.cancel?.();

  onScopeDispose(() => {
    disposed = true;
    cancel();
  }, true);

  const send = (...args: SendArgs<E>): Promise<SubmissionResult<E>> => {
    if (disposed || state.value.cancel) {
      return Promise.resolve({ kind: "cancelled" });
    }

    let settle!: (result: SubmissionResult<E>) => void;

    // oxlint-disable-next-line promise/avoid-new -- Bridge inertia's callback-based visit on ES2023.
    const promise = new Promise<SubmissionResult<E>>((resolve) => {
      settle = resolve;
    });

    let token: CancelToken | undefined;
    let stop: (() => void) | undefined;

    const finish = (result: SubmissionResult<E>) => {
      if (state.value.cancel !== abort) {
        return;
      }

      stop?.();
      state.value =
        result.kind === "failure" ? { failure: result.failure } : {};
      settle(result);
    };

    const abort = () => {
      finish({ kind: "cancelled" });
      token?.cancel();
    };

    const onProgress = (event?: HttpProgressEvent) => {
      if (state.value.cancel === abort && event) {
        const progress =
          event.percentage ??
          (event.total
            ? Math.round((100 * event.loaded) / event.total)
            : undefined);

        state.value = { cancel: abort, progress };
      }
    };

    // oxlint-disable-next-line anti-slop/no-unknown-parameters -- HTTP clients and user getters can throw arbitrary values.
    const failed = (error: unknown) => {
      if (error instanceof RequestError) {
        const { category, status, headers } = error;

        if (category === "cancelled") {
          return finish({ kind: "cancelled" });
        }

        if (category === "validation") {
          // SAFETY: executeJson parsed this endpoint's error map before rejection.
          return finish({
            kind: "invalid",
            errors: error.errors as Validation<Wire<E>["body"]>,
          });
        }

        if (category === "http" && status !== null) {
          return finish({
            kind: "failure",
            failure: { category, status, headers },
          });
        }

        if (category === "protocol") {
          return finish({ kind: "failure", failure: { category, status } });
        }
      }

      const network =
        error instanceof HttpNetworkError ||
        (error instanceof RequestError && error.category === "network");

      finish({
        kind: "failure",
        failure: {
          category: network ? "network" : "preparation",
          status: null,
        },
      });
    };

    state.value = { cancel: abort };

    // Synchronous watchers can cancel or dispose the attempt before dispatch.
    if (state.value.cancel !== abort) {
      return promise;
    }

    try {
      const destination = toValue(target);

      if (!sameAction(destination)) {
        throw new TypeError("A submission getter must keep the same endpoint.");
      }

      if (typeof target === "function") {
        const { url, locale } = destination;
        stop = watch(
          () => {
            try {
              const current = target();

              return (
                sameAction(current) &&
                current.url === url &&
                current.locale === locale
              );
            } catch {
              return false;
            }
          },
          abort,
          { flush: "sync" }
        );
      }

      const body = action.bodyless ? undefined : args[0];

      if (action.kind === "mutation") {
        const controller = new AbortController();
        token = { cancel: () => controller.abort() };
        void executeJson(destination, body, controller.signal, onProgress)
          .then((data) =>
            // SAFETY: Only mutations carry a result.
            finish({ kind: "success", data } as Success<E>)
          )
          .catch(failed);

        return promise;
      }

      assertOrigin(destination.url);
      // SAFETY: Generated metadata chooses the options position, never the DTO's keys.
      const options = args[action.bodyless ? 0 : 1] as VisitOptions | undefined;
      let outcome: SubmissionResult<E> = { kind: "cancelled" };
      const abortVisit = () => finish({ kind: "cancelled" });

      router.visit(destination.url, {
        method: destination.method,
        // SAFETY: Generated inputs are JSON request values or browser FormData.
        data: encodeBody(action, body) as RequestPayload,
        preserveState: options?.preserveState ?? true,
        preserveScroll: options?.preserveScroll ?? true,
        replace: options?.replace ?? false,
        invalidateCacheTags: options?.invalidateCacheTags ?? [],
        errorBag: `liaison-${crypto.getRandomValues(new Uint32Array(4)).join("-")}`,
        onCancelToken(value) {
          token = value;

          if (state.value.cancel !== abort) {
            value.cancel();
          }
        },
        onProgress,
        onSuccess() {
          // SAFETY: Redirecting visits have no JSON result.
          outcome = { kind: "success" } as Success<E>;
        },
        onError(errors) {
          // SAFETY: Inertia selected this attempt's bag.
          outcome = {
            kind: "invalid",
            errors: errors as Validation<Wire<E>["body"]>,
          };
        },
        onHttpException({ status, headers }) {
          outcome = {
            kind: "failure",
            failure:
              status >= 200 && status < 300
                ? { category: "protocol", status }
                : {
                    category: "http",
                    status,
                    headers: responseHeaders(headers),
                  },
          };

          return false;
        },
        onNetworkError(error) {
          failed(error);

          return false;
        },
        onCancel: abortVisit,
        onFinish: () => finish(outcome),
      });

      // Inertia issues a token synchronously except when a before listener vetoes.
      if (!token) {
        abortVisit();
      }
    } catch (error) {
      failed(error);
    }

    return promise;
  };

  return {
    send,
    cancel,
    get processing() {
      return state.value.cancel !== undefined;
    },
    get progress() {
      return state.value.progress ?? null;
    },
    get failure() {
      return state.value.failure;
    },
  };
};
