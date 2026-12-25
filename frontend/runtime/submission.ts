/* oxlint-disable anti-slop/no-runtime-typeof, promise/prefer-await-to-callbacks -- Adapt inertia visit callbacks and getter destinations. */
import { HttpNetworkError, router } from "@inertiajs/core";
import type {
  CancelToken,
  HttpProgressEvent,
  RequestPayload,
} from "@inertiajs/core";
import { getCurrentScope, onScopeDispose, shallowRef, watch } from "vue";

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
  const read = () => (typeof target === "function" ? target() : target);
  const action = read().endpoint;
  const processing = shallowRef(false);
  const failure = shallowRef<Failure>();
  const progress = shallowRef<number | null>(null);
  let disposed = false;
  let active: (() => void) | undefined;
  const cancel = () => active?.();

  if (getCurrentScope()) {
    onScopeDispose(() => {
      disposed = true;
      cancel();
    });
  }

  const send = (...args: SendArgs<E>): Promise<SubmissionResult<E>> => {
    if (disposed || active) {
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
      if (active !== abort) {
        return;
      }

      stop?.();
      active = undefined;
      progress.value = null;
      failure.value = result.kind === "failure" ? result.failure : undefined;
      processing.value = false;
      settle(result);
    };

    const abort = () => {
      finish({ kind: "cancelled" });
      token?.cancel();
    };

    const onProgress = (event?: HttpProgressEvent) => {
      if (active === abort && event) {
        progress.value =
          event.percentage ??
          (event.total ? Math.round((100 * event.loaded) / event.total) : null);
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

    active = abort;
    failure.value = undefined;
    processing.value = true;

    try {
      const destination = read();

      if (
        destination.endpoint.name !== action.name ||
        destination.method !== action.method ||
        destination.endpoint.kind !== action.kind
      ) {
        throw new TypeError("A submission getter must keep the same endpoint.");
      }

      if (typeof target === "function") {
        stop = watch(
          () => {
            try {
              const { endpoint, method, url, locale } = read();

              return JSON.stringify([
                endpoint.name,
                endpoint.kind,
                method,
                url,
                locale,
              ]);
            } catch {
              return null;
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

          if (active !== abort) {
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
      return processing.value;
    },
    get progress() {
      return progress.value;
    },
    get failure() {
      return failure.value;
    },
  };
};
