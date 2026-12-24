/* oxlint-disable promise/avoid-new, promise/prefer-await-to-callbacks, node/callback-return, anti-slop/no-runtime-typeof, anti-slop/no-chained-type-assertions -- This module adapts Inertia's callback lifecycle to a promise; the target/getter union and disabled optimistic sentinel are deliberate boundaries. */
import { HttpNetworkError, router } from "@inertiajs/core";
import type {
  CancelToken,
  RequestPayload,
  VisitOptions,
} from "@inertiajs/core";
import { getCurrentScope, onScopeDispose, shallowRef, watch } from "vue";

import type { Endpoint, Target, WriteEndpoint } from "./endpoint.js";
import { executeJson, RequestError } from "./json.js";
import type { Validation } from "./json.js";
import type { Wire } from "./routing.js";

export type FormEndpoint = WriteEndpoint<"form" | "mutation">;

export type FormBody<E extends Endpoint> = Wire<E>["body"] extends undefined
  ? Record<string, never>
  : NonNullable<Wire<E>["body"]>;

type Destination<E extends FormEndpoint> = Target<E> | (() => Target<E>);

export type FormTarget<
  E extends FormEndpoint,
  Allowed = object | undefined,
> = Destination<E> &
  (Wire<E>["body"] extends undefined
    ? undefined extends Allowed
      ? unknown
      : never
    : FormBody<E> extends Allowed
      ? Extract<Wire<E>["body"], readonly unknown[]> extends never
        ? unknown
        : never
      : never);

export interface SubmissionFailure {
  status: number | null;
  category: "http" | "network" | "protocol" | "preparation";
}

type Success<E extends FormEndpoint> =
  E extends WriteEndpoint<"mutation">
    ? { kind: "success"; data: Wire<E>["result"] }
    : { kind: "success" };

export type SubmissionResult<E extends FormEndpoint> =
  | Success<E>
  | { kind: "invalid"; errors: Validation<FormBody<E>> }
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

export type SubmitArgs<E extends FormEndpoint> = E["capability"] extends "form"
  ? [options?: SubmissionOptions<FormBody<E>>]
  : [];

type SendArgs<E extends FormEndpoint> = E["capability"] extends "form"
  ? [payload: FormBody<E>, options?: SubmissionOptions<FormBody<E>>]
  : Wire<E>["body"] extends undefined
    ? []
    : undefined extends Wire<E>["body"]
      ? [payload?: FormBody<E>]
      : [payload: FormBody<E>];

export const useSubmission = <E extends FormEndpoint>(
  target: FormTarget<E>
): {
  readonly processing: boolean;
  readonly failure: SubmissionFailure | undefined;
  cancel: () => void;
  send: (...args: SendArgs<E>) => Promise<SubmissionResult<E>>;
} => createSubmission<E>(target);

/** Both transports share the same active request and optional model store. */
export const createSubmission = <E extends FormEndpoint>(
  target: Destination<E>,
  model?: {
    prepare: () => FormBody<E>;
    success: () => void;
    invalid: (errors: Validation<FormBody<E>>) => void;
  }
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

      return JSON.stringify([
        value.endpoint.name,
        value.endpoint.capability,
        value.method,
        value.url,
        value.locale,
      ]);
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
    body?: FormBody<E>,
    options: SubmissionOptions<FormBody<E>> = {}
  ): Promise<SubmissionResult<E>> => {
    if (disposed || active) {
      return Promise.resolve({ kind: "cancelled" });
    }

    let settle!: (result: SubmissionResult<E>) => void;

    const promise = new Promise<SubmissionResult<E>>((resolve) => {
      settle = resolve;
    });

    const startedAt = identity();
    let token: CancelToken | undefined;
    let outcome: SubmissionResult<E> | undefined;
    let settled = false;
    const current = () => !settled && !disposed && startedAt === identity();

    const finish = (result: SubmissionResult<E>) => {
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
        destination.endpoint.capability !== action.capability ||
        destination.method !== action.method
      ) {
        throw new Error("A form target getter must keep the same action.");
      }

      const payload = model ? model.prepare() : body;

      if (!current()) {
        finish({ kind: "cancelled" });

        return promise;
      }

      if (action.capability === "mutation") {
        const controller = new AbortController();
        token = { cancel: () => controller.abort() };

        const submitJson = async () => {
          try {
            const data = await executeJson<Wire<E>["result"], FormBody<E>>(
              destination,
              payload,
              controller.signal
            );

            if (current()) {
              model?.success();
            }

            // SAFETY: Only JSON mutations return the endpoint's result.
            finish({ kind: "success", data } as Success<E>);
          } catch (error) {
            if (!(error instanceof RequestError)) {
              failed("preparation");
            } else if (error.category === "cancelled") {
              finish({ kind: "cancelled" });
            } else if (error.category === "validation") {
              // SAFETY: executeJson validated this request's wire errors; catch erases the generic.
              const errors = error.errors as Validation<FormBody<E>>;

              if (current()) {
                invoke(() => model?.invalid(errors));
              }

              finish({ kind: "invalid", errors });
            } else {
              failed(error.category, error.status);
            }
          }
        };

        void submitJson();

        return promise;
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
            // SAFETY: A redirect visit has no JSON result.
            outcome = { kind: "success" } as Success<E>;
            await invokeAsync(() => {
              model?.success();

              return options.onSuccess?.(page);
            });
          }
        },
        async onError(errors) {
          if (current()) {
            // SAFETY: Inertia has selected this instance's server error bag.
            const validation = errors as Validation<FormBody<E>>;
            outcome = { kind: "invalid", errors: validation };
            await invokeAsync(() => {
              model?.invalid(validation);

              return options.onError?.(validation);
            });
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
