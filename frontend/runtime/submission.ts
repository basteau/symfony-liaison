/* oxlint-disable promise/avoid-new, promise/prefer-await-to-callbacks, node/callback-return, anti-slop/no-runtime-typeof, anti-slop/no-chained-type-assertions -- This module adapts Inertia's callback lifecycle to a promise; the target/getter union and disabled optimistic sentinel are deliberate boundaries. */
import { HttpNetworkError, router } from "@inertiajs/core";
import type {
  CancelToken,
  RequestPayload,
  VisitOptions,
} from "@inertiajs/core";
import { getCurrentScope, onScopeDispose, shallowRef, watch } from "vue";

import type { Endpoint, Target, WriteEndpoint } from "./endpoint.js";
import type { Validation } from "./json.js";
import type { Wire } from "./routing.js";

export type FormBody<E extends Endpoint> = Wire<E>["body"] extends undefined
  ? Record<string, never>
  : Wire<E>["body"];

export type FormTarget<E extends WriteEndpoint<"form">> =
  | Target<E>
  | (() => Target<E>);

export interface SubmissionFailure {
  status: number | null;
  category: "http" | "network" | "protocol" | "preparation";
}

export type SubmissionResult<T> =
  | { kind: "success" }
  | { kind: "invalid"; errors: Validation<T> }
  | { kind: "failure"; failure: SubmissionFailure }
  | { kind: "cancelled" };

/** Only ordinary redirecting visits; destinations and payloads come from the target. */
export type SubmissionOptions<T> = Omit<
  VisitOptions,
  | "method"
  | "url"
  | "data"
  | "onError"
  | "component"
  | "pageProps"
  | "optimistic"
  | "prefetch"
  | "cached"
  | "errorBag"
> & {
  onError?: (errors: Validation<T>) => void | Promise<void>;
};

let nextBag = 0;

/** Inertia owns navigation, redirect/error handling, multipart encoding and write hooks. */
export const useSubmission = <E extends WriteEndpoint<"form">>(
  target: FormTarget<E>
) => {
  const read = () => (typeof target === "function" ? target() : target);
  const action = read().endpoint;
  nextBag += 1;
  const errorBag = `liaison-${nextBag}`;
  const processing = shallowRef(false);
  const failure = shallowRef<SubmissionFailure>();
  let disposed = false;
  let active: { cancel: () => void } | undefined;

  // Compare values, not target object identity: generated getters return fresh objects.
  const identity = () => {
    try {
      const value = read();

      return JSON.stringify([value.endpoint.name, value.method, value.url]);
    } catch {
      return null;
    }
  };

  const cancel = () => active?.cancel();
  const stop = watch(identity, cancel, { flush: "sync" });

  if (getCurrentScope()) {
    onScopeDispose(() => {
      disposed = true;
      cancel();
      stop();
    });
  }

  const send = (
    payload: FormBody<NoInfer<E>>,
    options: SubmissionOptions<FormBody<E>> = {}
  ): Promise<SubmissionResult<FormBody<E>>> => {
    if (disposed || active) {
      return Promise.resolve({ kind: "cancelled" });
    }

    let settle!: (result: SubmissionResult<FormBody<E>>) => void;

    const promise = new Promise<SubmissionResult<FormBody<E>>>((resolve) => {
      settle = resolve;
    });

    const startedAt = identity();
    let token: CancelToken | undefined;
    let outcome: SubmissionResult<FormBody<E>> | undefined;
    let settled = false;
    const current = () => !settled && !disposed && startedAt === identity();

    const finish = (result: SubmissionResult<FormBody<E>>) => {
      if (settled) {
        return;
      }

      const accepted = current() ? result : { kind: "cancelled" as const };
      settled = true;

      if (active === request) {
        active = undefined;
        processing.value = false;

        if (accepted.kind === "failure") {
          failure.value = accepted.failure;
        }
      }

      settle(accepted);
    };

    const request = {
      cancel() {
        token?.cancel();
        finish({ kind: "cancelled" });
      },
    };

    const failed = (
      category: SubmissionFailure["category"],
      status: number | null = null
    ) => {
      outcome = { kind: "failure", failure: { status, category } };
      finish(outcome);
      token?.cancel();
    };

    // Callback failures must not escape Inertia's asynchronous request preparation.
    const invoke = <T>(callback: () => T): T | undefined => {
      try {
        return callback();
      } catch {
        failed("preparation");

        return undefined;
      }
    };

    const invokeAsync = async (callback: () => void | Promise<void>) => {
      try {
        await callback();
      } catch {
        failed("preparation");
      }
    };

    active = request;
    processing.value = true;
    failure.value = undefined;

    try {
      const destination = read();

      if (
        destination.endpoint.name !== action.name ||
        destination.endpoint.capability !== "form" ||
        destination.method !== action.method
      ) {
        throw new Error("A form target getter must keep the same action.");
      }

      router.visit(destination.url, {
        preserveState: true,
        preserveScroll: true,
        ...options,
        method: destination.method,
        // SAFETY: Generated form DTOs contain Inertia-compatible wire values.
        data: payload as RequestPayload,
        errorBag,
        component: null,
        pageProps: null,
        prefetch: false,
        cached: false,
        // SAFETY: Inertia 3.11 tests this value by truthiness and ??; false also blocks inherited router.optimistic().
        optimistic: false as unknown as NonNullable<VisitOptions["optimistic"]>,
        onBefore(visit) {
          const allowed = invoke(() => options.onBefore?.(visit));

          return current() && allowed !== false;
        },
        onCancelToken(value) {
          token = value;

          if (!current()) {
            value.cancel();

            return;
          }

          invoke(() => options.onCancelToken?.(value));
        },
        onStart(visit) {
          if (current()) {
            invoke(() => options.onStart?.(visit));
          }
        },
        onProgress(progress) {
          if (current()) {
            invoke(() => options.onProgress?.(progress));
          }
        },
        async onSuccess(page) {
          if (current()) {
            outcome = { kind: "success" };
            await invokeAsync(() => options.onSuccess?.(page));
          }
        },
        async onError(errors) {
          if (current()) {
            // SAFETY: Inertia has selected this instance's server error bag.
            const validation = errors as Validation<FormBody<E>>;
            outcome = { kind: "invalid", errors: validation };
            await invokeAsync(() => options.onError?.(validation));
          }
        },
        onHttpException(response) {
          if (current()) {
            outcome = {
              kind: "failure",
              failure: {
                status: response.status,
                category:
                  response.status >= 200 && response.status < 300
                    ? "protocol"
                    : "http",
              },
            };
            invoke(() => options.onHttpException?.(response));
          }

          return false;
        },
        onNetworkError(error) {
          if (current()) {
            outcome = {
              kind: "failure",
              failure: {
                status: null,
                category:
                  error instanceof HttpNetworkError ? "network" : "preparation",
              },
            };
            invoke(() => options.onNetworkError?.(error));
          }

          return false;
        },
        onCancel() {
          if (current()) {
            outcome = { kind: "cancelled" };
            invoke(() => options.onCancel?.());
          }
        },
        onFinish(visit) {
          if (current()) {
            invoke(() => options.onFinish?.(visit));
          }

          finish(outcome ?? { kind: "cancelled" });
        },
      });

      // Ordinary writes issue their token synchronously. A before veto has no finish event.
      if (!token) {
        finish({ kind: "cancelled" });
      }
    } catch {
      failed("preparation");
    }

    return promise;
  };

  return {
    send,
    cancel,
    get processing() {
      return processing.value;
    },
    get failure() {
      return failure.value;
    },
  };
};
