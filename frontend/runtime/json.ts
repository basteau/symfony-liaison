/* oxlint-disable anti-slop/no-unknown-parameters, anti-slop/no-runtime-typeof -- This module is the JSON transport parsing boundary. */
import {
  http,
  HttpCancelledError,
  HttpNetworkError,
  HttpResponseError,
} from "@inertiajs/core";
import type { FormDataErrors, HttpResponse, Method } from "@inertiajs/core";

import type { Endpoint, Target, WriteEndpoint } from "./endpoint.js";
import type { Wire } from "./routing.js";

export type Read = Endpoint & { capability: "query"; method: "get" };

export type Write = WriteEndpoint<"mutation">;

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

export class RequestError<Input = unknown> extends Error {
  readonly category:
    | "http"
    | "network"
    | "protocol"
    | "validation"
    | "cancelled";
  readonly status: number | null;
  readonly errors: Validation<Input>;
  readonly route?: string;

  constructor(
    category: RequestError["category"],
    status: number | null = null,
    errors: Validation<Input> = {},
    route?: string
  ) {
    super(`Liaison request failed: ${category}${status ? ` (${status})` : ""}`);
    this.name = "RequestError";
    this.category = category;
    this.status = status;
    this.errors = errors;
    this.route = route;
  }
}

export const isValidationError = <E extends Read | Write>(
  error: unknown,
  target: Target<E>
): error is RequestError<E extends Read ? Wire<E>["query"] : Wire<E>["body"]> =>
  error instanceof RequestError &&
  error.category === "validation" &&
  error.route === target.endpoint.name;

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

const normalize = <T, Input>(response: HttpResponse, route: string): T => {
  if (response.status === 204) {
    // SAFETY: Symfony answers void and null results with 204. Both have the generated type null.
    return null as T;
  }

  let value: unknown;

  try {
    value = JSON.parse(response.data);
  } catch {
    throw new RequestError(
      response.status >= 300 ? "http" : "protocol",
      response.status
    );
  }

  if (response.status === 422) {
    const errors = validation(value);

    if (errors) {
      // SAFETY: Symfony emits mapped DTO paths; each parsed message is a string.
      throw new RequestError<Input>(
        "validation",
        422,
        errors as Validation<Input>,
        route
      );
    }
  }

  if (response.status < 200 || response.status >= 300) {
    throw new RequestError("http", response.status);
  }

  // SAFETY: Successful JSON follows the generated server return contract. No runtime DTO schema is generated.
  return value as T;
};

/** Normalize only transport failures; unexpected application errors still reject. */
export const executeJson = async <T, Input>(
  target: Target & { readonly method: Method },
  body: unknown,
  signal?: AbortSignal
): Promise<T> => {
  if (typeof window === "undefined") {
    throw new RequestError("protocol");
  }

  if (signal?.aborted) {
    throw new RequestError("cancelled");
  }

  let response: HttpResponse;

  try {
    response = await http.getClient().request({
      method: target.method,
      url: target.url,
      data: body,
      signal,
      headers:
        body === undefined
          ? { Accept: "application/json" }
          : { Accept: "application/json", "Content-Type": "application/json" },
    });
  } catch (error) {
    if (error instanceof HttpCancelledError || signal?.aborted) {
      throw new RequestError("cancelled");
    }

    if (error instanceof HttpResponseError) {
      ({ response } = error);
    } else if (error instanceof HttpNetworkError) {
      throw new RequestError("network");
    } else {
      throw error;
    }
  }

  if (signal?.aborted) {
    throw new RequestError("cancelled");
  }

  return normalize<T, Input>(response, target.endpoint.name);
};

export function request<E extends Read>(
  target: Target<E>,
  options?: { signal?: AbortSignal }
): Promise<Wire<E>["result"]>;
export function request<E extends Write>(
  target: Target<E>,
  ...args: undefined extends Wire<NoInfer<E>>["body"]
    ? [body?: Wire<E>["body"]]
    : [body: Wire<NoInfer<E>>["body"]]
): Promise<Wire<E>["result"]>;
export function request(target: Target<Read | Write>, input?: unknown) {
  if (target.method === "get") {
    // SAFETY: The GET overload accepts only request options.
    return executeJson(
      target,
      undefined,
      (input as { signal?: AbortSignal } | undefined)?.signal
    );
  }

  return executeJson(target, input);
}
