/* oxlint-disable anti-slop/no-unknown-parameters, anti-slop/no-runtime-typeof -- This module is the JSON transport parsing boundary. */
import {
  http,
  HttpCancelledError,
  HttpNetworkError,
  HttpResponseError,
} from "@inertiajs/core";
import type {
  FormDataErrors,
  HttpRequestConfig,
  HttpResponse,
} from "@inertiajs/core";

export interface Failure {
  status: number | null;
}

// Inertia skips indexed keys on optional arrays. Errors describe submitted rows,
// so traverse their non-null shape without changing the editable payload type.
type ErrorFields<T> = T extends Blob | Date
  ? T
  : T extends object
    ? { [K in keyof T]-?: ErrorFields<NonNullable<T[K]>> }
    : T;

export type Validation<T> = Partial<
  FormDataErrors<ErrorFields<NonNullable<T>>>
> & {
  _form?: string;
};

export type JsonResult<T, Input> =
  | { kind: "success"; data: T }
  | { kind: "validation"; errors: Validation<Input> }
  | { kind: "failure"; failure: Failure }
  | { kind: "cancelled" };

const validation = (value: unknown): Record<string, string> | undefined => {
  if (!value || typeof value !== "object" || !("errors" in value)) {
    return;
  }

  const { errors } = value;

  if (!errors || typeof errors !== "object" || Array.isArray(errors)) {
    return;
  }

  const result: Record<string, string> = {};

  for (const [field, messages] of Object.entries(errors)) {
    const message = Array.isArray(messages) ? messages[0] : messages;

    if (typeof message !== "string") {
      return;
    }

    result[field] = message;
  }

  return result;
};

const normalize = <T, Input>(response: HttpResponse): JsonResult<T, Input> => {
  if (response.status === 204) {
    // SAFETY: Symfony answers void and null results with 204. Both have the generated type null.
    return { kind: "success", data: null as T };
  }

  let value: unknown;

  try {
    value = JSON.parse(response.data);
  } catch {
    return { kind: "failure", failure: { status: response.status } };
  }

  if (response.status === 422) {
    const errors = validation(value);

    if (errors) {
      // SAFETY: Symfony emits mapped DTO paths; each parsed message is a string.
      return { kind: "validation", errors: errors as Validation<Input> };
    }
  }

  if (response.status < 200 || response.status >= 300) {
    return { kind: "failure", failure: { status: response.status } };
  }

  // SAFETY: Successful JSON follows the generated server return contract. No runtime DTO schema is generated.
  return { kind: "success", data: value as T };
};

/** Normalize only transport failures; unexpected application errors still reject. */
export const requestJson = async <T, Input>(
  config: HttpRequestConfig
): Promise<JsonResult<T, Input>> => {
  let response: HttpResponse;

  try {
    response = await http.getClient().request({
      ...config,
      headers: { Accept: "application/json", ...config.headers },
    });
  } catch (error) {
    if (
      error instanceof HttpCancelledError ||
      (config.signal?.aborted &&
        error instanceof DOMException &&
        error.name === "AbortError")
    ) {
      return { kind: "cancelled" };
    }

    if (error instanceof HttpResponseError) {
      return normalize<T, Input>(error.response);
    }

    if (error instanceof HttpNetworkError) {
      return { kind: "failure", failure: { status: null } };
    }

    throw error;
  }

  return config.signal?.aborted
    ? { kind: "cancelled" }
    : normalize<T, Input>(response);
};
